<?php

declare(strict_types=1);

namespace App\Services\AI;

use Illuminate\Http\Client\Factory as HttpFactory;

/**
 * For the rare hard cases — UnknownDom state, multi-step recovery — the
 * heuristics in ExceptionClassifier and the simple prefix-steps in
 * RetryPolicy aren't enough. RecoveryPlanner asks Opus to look at the
 * screenshot and propose a short recovery sequence.
 *
 * Output is constrained to a fixed schema (max 5 steps, only the
 * actions we know how to execute), so the model can't smuggle in
 * arbitrary behaviour.
 */
final class RecoveryPlanner
{
    private const MAX_RECOVERY_STEPS = 5;

    public function __construct(
        private readonly ModelRouter $router,
        private readonly HttpFactory $http,
    ) {}

    /**
     * @return array<int, array<string, mixed>>  short, executable recovery steps; empty = no plan
     */
    public function plan(string $screenshotPath, string $domSnapshot, string $failureContext): array
    {
        $tier = $this->router->tierFor('recovery_plan');

        // TODO: Real implementation:
        //   1. Encode screenshot to base64
        //   2. POST /v1/messages with system prompt enforcing JSON schema
        //   3. Validate the returned plan: each step's action must be in
        //      the executable allow-list, selectors must parse, etc.
        //   4. Return [] if validation fails — never half-applied plans.
        $this->router->recordCall($tier);

        // Mock: empty plan = "I don't know what to do here" → escalate.
        return [];
    }
}
