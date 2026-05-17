<?php

declare(strict_types=1);

namespace App\Services\Orchestrator;

use App\Enums\ExceptionType;
use App\Enums\RunStatus;
use App\Enums\RunStepOutcome;
use App\Events\RunCompleted;
use App\Events\RunExceptionRaised;
use App\Events\RunStarted;
use App\Events\RunStepCompleted;
use App\Models\Run;
use App\Models\RunEvent;
use App\Models\RunException;
use App\Services\AI\ModelRouter;
use App\Services\Browser\BrowserSession;
use App\Services\Telemetry\CostTracker;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Executes one Run, end to end. Called from ExecuteRunJob.
 *
 * Loop shape:
 *
 *   for each step:
 *     observe drift → resolve element → execute → record event
 *     on exception:
 *       classify → RetryPolicy.decide()
 *         retry  → sleep, prefix recovery steps, continue
 *         escalate → write RunException, transition to Blocked, exit
 *     update Run.current_step_ordinal
 *
 *   transition to Success or Failed; broadcast RunCompleted.
 *
 * Stays in this single file on purpose. The control flow is gnarly
 * (retry vs escalate, drift vs no-drift, exception vs assertion fail),
 * and splitting it three ways makes it harder to read end-to-end.
 */
final class RunExecutor
{
    public function __construct(
        private readonly BrowserSession        $browser,
        private readonly DriftDetector         $driftDetector,
        private readonly ElementResolver       $elementResolver,
        private readonly ExceptionClassifier   $classifier,
        private readonly RetryPolicy           $retryPolicy,
        private readonly PortalCircuitBreaker  $breaker,
        private readonly ModelRouter           $router,
        private readonly CostTracker           $costs,
    ) {}

    public function execute(Run $run): void
    {
        $startedAt = microtime(true);
        $run->update(['started_at' => now()]);
        $run->transitionTo(RunStatus::Running);

        event(new RunStarted($run));
        $this->logEvent($run, 'info', 'run.started', null, "Run started (attempt {$run->attempt})");

        try {
            $this->browser->open($run->portal);

            $steps = $run->workflow_snapshot['steps'] ?? [];
            foreach ($steps as $step) {
                $this->executeStep($run, $step);
            }

            $this->finaliseSuccess($run, $startedAt);
        } catch (RunBlockedException $blocked) {
            // Escalated. Already transitioned to Blocked by the inner
            // handler; just record duration and exit.
            $this->finaliseBlocked($run, $startedAt);
        } catch (Throwable $e) {
            // Unhandled — neither retry nor escalate applied. Fail hard
            // and let the job's `failed()` hook tell the customer.
            $this->finaliseFailed($run, $startedAt, $e);
        } finally {
            $this->browser->close();
        }
    }

    /**
     * Execute a single step, handling drift, retries, and escalation
     * inline. Throws RunBlockedException if escalation fires — that's
     * caught by the outer loop and stops the run.
     *
     * @param  array<string, mixed>  $step
     */
    private function executeStep(Run $run, array $step): void
    {
        $ordinal = (int) ($step['ordinal'] ?? 0);
        $attempts = 0;

        while (true) {
            $run->update(['current_step_ordinal' => $ordinal]);

            try {
                // (a) Drift check — only for steps that target a selector.
                if (!empty($step['selector'])) {
                    $drift = $this->driftDetector->score(
                        expectedFingerprint: $step['fingerprint'] ?? [],
                        currentDomSnapshot:  $this->browser->snapshotDom(),
                        currentScreenshot:   null,
                    );

                    if ($drift > (float) config('orchestrator.drift.threshold')) {
                        $resolved = $this->elementResolver->resolve($step, $drift);
                        if ($resolved === null) {
                            throw new \RuntimeException("Selector did not resolve after re-anchor attempt (drift={$drift})");
                        }
                        $step['selector'] = $resolved;

                        $this->logEvent($run, 'warn', 'step.re_anchored', $ordinal,
                            "Re-anchored selector after drift score {$drift}",
                            ['drift' => $drift, 'new_selector' => $resolved],
                        );
                    }
                }

                // (b) Execute the action.
                $this->browser->execute($step);

                // (c) Success path — log + broadcast.
                $this->logEvent($run, 'success', 'step.completed', $ordinal,
                    "Completed: {$step['action']} {$step['selector']}",
                );
                event(new RunStepCompleted($run, $ordinal, RunStepOutcome::Success));

                return;

            } catch (Throwable $e) {
                $attempts++;
                $classification = $this->classifier->classify($e, [
                    'dom_snapshot'    => $this->browser->snapshotDom(),
                    'screenshot_path' => $this->browser->lastScreenshotPath(),
                ]);

                event(new RunExceptionRaised($run, $ordinal, $classification['type']));

                $decision = $this->retryPolicy->decide($classification['type'], $attempts - 1);

                if (!$decision->shouldRetry) {
                    $this->recordException($run, $ordinal, $classification, $attempts, autoRecovered: false);
                    $this->breaker->recordFailure($run->portal);
                    $run->update(['failure_reason' => $decision->reason]);
                    $run->transitionTo(RunStatus::Blocked);
                    throw new RunBlockedException($decision->reason);
                }

                // Retry path: log, sleep, and loop. If the policy
                // returned recovery prefix steps, run them first.
                $this->logEvent($run, 'warn', 'step.retry', $ordinal,
                    "Retrying after {$decision->afterSeconds}s — {$decision->reason}",
                    ['exception_type' => $classification['type']->value, 'attempt' => $attempts],
                );

                if ($decision->afterSeconds > 0) {
                    sleep($decision->afterSeconds);
                }

                foreach ($decision->prefixSteps as $recoveryStep) {
                    $this->browser->execute($recoveryStep);
                }

                // Loop continues; the failing step gets one more shot.
                if ($attempts >= 10) {
                    // Defence in depth — even with policy, never infinite-loop.
                    throw new \RuntimeException('Step exceeded hard-coded retry ceiling');
                }
            }
        }
    }

    private function finaliseSuccess(Run $run, float $startedAt): void
    {
        $duration = (int) ((microtime(true) - $startedAt) * 1000);
        $run->update([
            'finished_at' => now(),
            'duration_ms' => $duration,
            'cost_usd'    => round($this->router->totalSpent(), 4),
            'model_usage' => $this->router->usage(),
        ]);
        $run->transitionTo(RunStatus::Success);
        $this->breaker->recordSuccess($run->portal);
        $this->costs->record($run);
        event(new RunCompleted($run));
        $this->logEvent($run, 'success', 'run.completed', null, 'Run completed successfully');
    }

    private function finaliseBlocked(Run $run, float $startedAt): void
    {
        $duration = (int) ((microtime(true) - $startedAt) * 1000);
        $run->update([
            'finished_at' => now(),
            'duration_ms' => $duration,
            'cost_usd'    => round($this->router->totalSpent(), 4),
            'model_usage' => $this->router->usage(),
        ]);
        $this->costs->record($run);
        event(new RunCompleted($run));
    }

    private function finaliseFailed(Run $run, float $startedAt, Throwable $e): void
    {
        $duration = (int) ((microtime(true) - $startedAt) * 1000);
        $run->update([
            'finished_at'    => now(),
            'duration_ms'    => $duration,
            'cost_usd'       => round($this->router->totalSpent(), 4),
            'failure_reason' => 'Unhandled: ' . $e->getMessage(),
        ]);
        $run->transitionTo(RunStatus::Failed);
        $this->breaker->recordFailure($run->portal);
        $this->costs->record($run);
        event(new RunCompleted($run));
        $this->logEvent($run, 'error', 'run.failed', null, $e->getMessage());

        Log::error('Run failed unhandled', ['run_id' => $run->id, 'message' => $e->getMessage()]);
    }

    /**
     * @param  array{type: ExceptionType, detail: string, evidence: array<string,mixed>}  $classification
     */
    private function recordException(Run $run, int $ordinal, array $classification, int $attempts, bool $autoRecovered): void
    {
        RunException::create([
            'run_id'              => $run->id,
            'portal_id'           => $run->portal_id,
            'type'                => $classification['type'],
            'step_ordinal'        => $ordinal,
            'detail'              => $classification['detail'],
            'classifier_evidence' => $classification['evidence'],
            'auto_recovered'      => $autoRecovered,
            'attempts_made'       => $attempts,
            'resolved_at'         => $autoRecovered ? now() : null,
        ]);
    }

    /**
     * @param  array<string,mixed>|null  $context
     */
    private function logEvent(Run $run, string $level, string $type, ?int $ordinal, string $msg, ?array $context = null): void
    {
        RunEvent::create([
            'run_id'       => $run->id,
            'portal_id'    => $run->portal_id,
            'level'        => $level,
            'event_type'   => $type,
            'step_ordinal' => $ordinal,
            'message'      => $msg,
            'context'      => $context,
        ]);
    }
}

/**
 * Internal control-flow exception — caught by the outer executor only.
 * Not exported.
 */
final class RunBlockedException extends \RuntimeException {}
