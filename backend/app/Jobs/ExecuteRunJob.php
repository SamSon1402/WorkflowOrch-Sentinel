<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Run;
use App\Services\AI\ModelRouter;
use App\Services\Browser\BrowserSession;
use App\Services\Orchestrator\DriftDetector;
use App\Services\Orchestrator\ElementResolver;
use App\Services\Orchestrator\ExceptionClassifier;
use App\Services\Orchestrator\PortalCircuitBreaker;
use App\Services\Orchestrator\RetryPolicy;
use App\Services\Orchestrator\RunExecutor;
use App\Services\Telemetry\CostTracker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * One job, one Run, one portal queue. Dispatched by OrchestratorEngine
 * onto $portal->queueName() — see config/horizon.php for matching
 * supervisor blocks. ShouldBeUnique prevents double-dispatch on retry
 * from upstream controllers.
 */
final class ExecuteRunJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;     // 15 minutes
    public int $tries   = 1;       // Internal RetryPolicy owns retries; we don't retry the whole job
    public int $maxExceptions = 1;

    public function __construct(
        public readonly Run $run,
    ) {}

    public function uniqueId(): string
    {
        // Tied to the run + attempt — a manual retry bumps `attempt`
        // and gets a fresh lock.
        return "run-{$this->run->id}-att-{$this->run->attempt}";
    }

    public function handle(
        BrowserSession $browser,
        DriftDetector $drift,
        ElementResolver $resolver,
        ExceptionClassifier $classifier,
        RetryPolicy $retry,
        PortalCircuitBreaker $breaker,
        CostTracker $costs,
    ): void {
        $router = new ModelRouter(
            budgetUsd: (float) config('ai.budget_per_run_usd'),
        );

        $executor = new RunExecutor(
            browser:           $browser,
            driftDetector:     $drift,
            elementResolver:   $resolver,
            classifier:        $classifier,
            retryPolicy:       $retry,
            breaker:           $breaker,
            router:            $router,
            costs:             $costs,
        );

        $executor->execute($this->run);
    }

    /**
     * Last-resort hook — only fires if the executor itself failed in
     * an unrecoverable way (e.g. DB down). Normal failure paths are
     * already handled in the executor.
     */
    public function failed(\Throwable $exception): void
    {
        $this->run->update([
            'failure_reason' => 'Job died: ' . $exception->getMessage(),
        ]);
    }
}
