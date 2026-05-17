<?php

declare(strict_types=1);

namespace App\Services\Orchestrator;

use App\Enums\ExceptionType;

/**
 * Pure policy class. Given an exception type and the current attempt
 * count, returns one of three decisions:
 *
 *   • Retry(after_seconds) — retry in-band; executor sleeps then continues
 *   • Recover(prefix_steps) — prepend recovery steps to the workflow,
 *     then retry the failing step
 *   • Escalate              — out of recovery options; mark Blocked
 *
 * Pulled out as its own class because the policy is the single highest-
 * leverage tuning knob in the orchestrator. Centralising it lets ops
 * change behaviour from config without touching execution code.
 */
final class RetryPolicy
{
    public function decide(ExceptionType $type, int $attemptsSoFar): RetryDecision
    {
        $cfg = config("orchestrator.retry.{$type->value}");

        if ($cfg === null || ($cfg['mode'] ?? 'escalated') === 'escalated') {
            return RetryDecision::escalate("No auto-recovery policy for {$type->value}");
        }

        if ($attemptsSoFar >= (int) ($cfg['max'] ?? 0)) {
            return RetryDecision::escalate("Max attempts ({$cfg['max']}) reached for {$type->value}");
        }

        // Recovery steps prefixed to the workflow on retry. For popups
        // we dismiss before re-trying; for login we re-authenticate.
        $prefix = match ($type) {
            ExceptionType::PopupModal   => [['action' => 'click', 'selector' => '[aria-label="Close"], .modal-close, button:has-text("Dismiss")', 'value' => null]],
            ExceptionType::LoginExpired => [['action' => 're_authenticate', 'selector' => null, 'value' => null]],
            ExceptionType::LayoutDrift  => [['action' => 're_anchor',       'selector' => null, 'value' => null]],
            default => [],
        };

        $base   = (int) ($cfg['backoff'] ?? 0);
        $jitter = random_int(0, max(1, $base));   // up to 100% jitter
        $delay  = ($base * (2 ** $attemptsSoFar)) + $jitter;

        return RetryDecision::retry(
            afterSeconds: $delay,
            prefixSteps: $prefix,
            reason: "Auto-retry for {$type->value} (attempt " . ($attemptsSoFar + 1) . ")",
        );
    }
}
