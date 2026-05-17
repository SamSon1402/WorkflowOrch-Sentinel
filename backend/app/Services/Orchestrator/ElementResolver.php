<?php

declare(strict_types=1);

namespace App\Services\Orchestrator;

use App\Services\AI\ModelRouter;
use App\Services\Browser\BrowserSession;

/**
 * Re-anchoring layer. When DriftDetector reports drift > threshold for
 * a step, we ask the model to find the new equivalent element by
 * describing what we *want* (semantic intent from the original parse)
 * rather than where we used to find it (a now-stale CSS selector).
 *
 * Strategy order:
 *   1. Try the original selector — sometimes drift is overestimated.
 *   2. Try fallback selectors stored with the step (xpath, aria-label).
 *   3. Ask the LLM to look at the screenshot and produce a new selector.
 *      Validate that selector resolves to exactly one element before use.
 */
final class ElementResolver
{
    public function __construct(
        private readonly ModelRouter $router,
        private readonly BrowserSession $browser,
        private readonly float $reAnchorFailureThreshold,
    ) {}

    /**
     * Returns the working selector to use, or null if we give up and
     * the run should be escalated.
     *
     * @param  array<string, mixed>  $step
     */
    public function resolve(array $step, float $observedDriftScore): ?string
    {
        // (1) The original selector might still work even if drift is
        // borderline. Try it cheaply first.
        $original = $step['selector'] ?? null;
        if ($original && $this->browser->elementExists($original)) {
            return $original;
        }

        // (2) Fallback selectors recorded at parse time.
        foreach (($step['fallback_selectors'] ?? []) as $alt) {
            if ($this->browser->elementExists($alt)) return $alt;
        }

        // (3) Above the hard-fail threshold, don't even bother asking
        // the model — the page has changed too much to trust a guess.
        if ($observedDriftScore >= $this->reAnchorFailureThreshold) {
            return null;
        }

        return $this->reAnchorViaModel($step);
    }

    /**
     * @param  array<string, mixed>  $step
     */
    private function reAnchorViaModel(array $step): ?string
    {
        // The original parse recorded a human label ("Click 'Sign in'
        // button"), the original selector, and a target_box. We feed
        // all three plus the current screenshot to the model and ask
        // for a new selector.
        $tier = $this->router->tierFor('element_match');

        // TODO: Anthropic call with screenshot. The system prompt asks
        // for exactly one selector and instructs the model to return
        // null if uncertain — never a guess.
        $this->router->recordCall($tier);

        // Mock: pretend the model found a near-match. Validate it
        // resolves before returning.
        $candidate = $step['selector'] ?? null;
        if ($candidate && $this->browser->elementExists($candidate)) {
            return $candidate;
        }

        return null;
    }
}
