<?php

declare(strict_types=1);

namespace App\Services\Orchestrator;

/**
 * Result of RetryPolicy::decide(). Immutable; constructed via the named
 * factories so callers can't build an invalid (retry but no delay)
 * combination.
 */
final readonly class RetryDecision
{
    public function __construct(
        public bool   $shouldRetry,
        public int    $afterSeconds,
        /** @var array<int, array<string, mixed>> */
        public array  $prefixSteps,
        public string $reason,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $prefixSteps
     */
    public static function retry(int $afterSeconds, array $prefixSteps, string $reason): self
    {
        return new self(true, $afterSeconds, $prefixSteps, $reason);
    }

    public static function escalate(string $reason): self
    {
        return new self(false, 0, [], $reason);
    }
}
