<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Enums\ModelTier;
use App\Exceptions\ModelUnavailableException;
use Illuminate\Support\Facades\Log;

/**
 * Multi-model router with a per-run budget guardrail. Same pattern as
 * the parser project (ScreenFlow-Replay) — copied here rather than
 * shared because the two services are independently deployable and the
 * task→tier mappings differ.
 *
 * Lifecycle: one instance per Run. Owns spend accounting for that run.
 */
final class ModelRouter
{
    /** @var array<string, ModelTier> */
    private array $taskMap = [];

    private float $spentUsd = 0.0;
    /** @var array<string, int> */
    private array $callCounts = [];

    public function __construct(
        private readonly float $budgetUsd,
    ) {
        foreach (config('ai.tiers') as $tierKey => $tierConfig) {
            $tier = ModelTier::from($tierKey);
            foreach ($tierConfig['use_for'] ?? [] as $task) {
                $this->taskMap[$task] ??= $tier;
            }
        }
    }

    public function tierFor(string $task): ModelTier
    {
        $tier = $this->taskMap[$task] ?? ModelTier::from(config('ai.default_tier'));

        while ($this->isOverBudget($tier)) {
            $next = $tier->downgrade();
            if ($next === null) {
                throw new ModelUnavailableException(
                    "Run budget exhausted; cannot serve task '{$task}'."
                );
            }
            Log::warning('ModelRouter downgrade', [
                'task' => $task,
                'from' => $tier->value,
                'to'   => $next->value,
                'spent_usd' => $this->spentUsd,
            ]);
            $tier = $next;
        }

        return $tier;
    }

    public function recordCost(ModelTier $tier, int $tokensIn, int $tokensOut): void
    {
        $c = config($tier->configKey());
        $this->spentUsd += ($tokensIn  / 1000.0) * ($c['cost_in']  ?? 0)
                        + ($tokensOut / 1000.0) * ($c['cost_out'] ?? 0);
    }

    public function recordCall(ModelTier $tier): void
    {
        $this->callCounts[$tier->value] = ($this->callCounts[$tier->value] ?? 0) + 1;
    }

    public function totalSpent(): float
    {
        return $this->spentUsd;
    }

    /** @return array<string, int> */
    public function usage(): array
    {
        return $this->callCounts;
    }

    private function isOverBudget(ModelTier $tier): bool
    {
        $c = config($tier->configKey());
        // Orchestrator calls are typically smaller than parser calls
        // (no frames, just text + screenshot). Project: 1k in / 200 out.
        $projected = (1000 / 1000.0) * ($c['cost_in']  ?? 0)
                   + (200  / 1000.0) * ($c['cost_out'] ?? 0);

        return ($this->spentUsd + $projected) > $this->budgetUsd;
    }
}
