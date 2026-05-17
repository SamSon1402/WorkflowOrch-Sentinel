<?php

declare(strict_types=1);

namespace App\Services\Orchestrator;

use App\Services\AI\ModelRouter;

/**
 * Computes how far the current DOM has drifted from the fingerprint we
 * captured when the workflow was first parsed. A high drift score
 * means selectors are likely to fail — we re-anchor before executing.
 *
 * Two signals combined:
 *   1. Structural similarity (cheap): compare CSS class soup and tag
 *      sequence around the expected selector. Pure PHP, no model call.
 *   2. Semantic similarity (expensive): when structural is ambiguous,
 *      ask haiku-vision to compare screenshots. Gated by threshold so
 *      we only pay for it when it might change the decision.
 */
final class DriftDetector
{
    private const STRUCTURAL_AMBIGUOUS_LO = 0.30;
    private const STRUCTURAL_AMBIGUOUS_HI = 0.70;

    public function __construct(
        private readonly ModelRouter $router,
    ) {}

    /**
     * Returns a drift score in [0.0, 1.0]. Higher = more drift.
     *
     * @param  array<string, mixed>  $expectedFingerprint  captured at parse time
     * @param  string                $currentDomSnapshot
     * @param  string|null           $currentScreenshot
     */
    public function score(array $expectedFingerprint, string $currentDomSnapshot, ?string $currentScreenshot = null): float
    {
        $structural = $this->structuralDrift($expectedFingerprint, $currentDomSnapshot);

        // If structural drift is unambiguously low or high, we're done.
        // Only the murky middle range justifies an LLM call.
        if ($structural <= self::STRUCTURAL_AMBIGUOUS_LO || $structural >= self::STRUCTURAL_AMBIGUOUS_HI) {
            return $structural;
        }
        if ($currentScreenshot === null) {
            return $structural;
        }

        $semantic = $this->semanticDrift($expectedFingerprint, $currentScreenshot);

        // Weighted blend favouring whichever signal is more confident.
        // If they agree, we converge fast; if they disagree, we lean
        // toward the higher (more conservative — safer to re-anchor).
        return max($structural, $semantic);
    }

    /**
     * @param  array<string, mixed>  $fp
     */
    private function structuralDrift(array $fp, string $dom): float
    {
        $expectedTokens = (array) ($fp['tokens'] ?? []);
        if (empty($expectedTokens)) return 1.0;

        // Cheap Jaccard distance on the class/tag soup. The full
        // production version uses a locality-sensitive hash of the
        // DOM subtree around the selector — this gives the basic idea.
        $observedTokens = preg_split('/[\s<>"\'=]+/', strtolower($dom)) ?: [];
        $observedTokens = array_unique(array_filter($observedTokens));
        $expected       = array_unique($expectedTokens);

        $intersect = count(array_intersect($expected, $observedTokens));
        $union     = count(array_unique([...$expected, ...$observedTokens]));

        if ($union === 0) return 1.0;

        $similarity = $intersect / $union;
        return 1.0 - $similarity; // drift = 1 - similarity
    }

    /**
     * @param  array<string, mixed>  $fp
     */
    private function semanticDrift(array $fp, string $screenshotPath): float
    {
        // TODO: Real implementation sends $fp['anchor_image'] + current
        // screenshot to haiku-vision and asks for a similarity score in
        // [0,1]. Mock returns a midpoint so the structural signal wins
        // in test environments.
        $tier = $this->router->tierFor('drift_classification');
        $this->router->recordCall($tier);
        return 0.5;
    }
}
