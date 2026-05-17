<?php

declare(strict_types=1);

namespace App\Services\Browser;

use App\Models\Portal;

/**
 * Thin facade over a remote Playwright session. Real implementation
 * connects over WS to a Playwright server (env: PLAYWRIGHT_WS_ENDPOINT)
 * and proxies commands. PHP is the orchestration brain; Playwright (Node)
 * is the browser driver — keeps each language doing what it's best at.
 *
 * The mock implementation here returns deterministic-ish outcomes so
 * the pipeline runs end-to-end without a real browser. Every 6th call
 * raises a random exception type — useful for proving the retry path
 * works without staging a real flaky portal.
 */
final class BrowserSession
{
    private int $callCount = 0;
    private ?string $currentDom = null;
    private ?string $lastScreenshot = null;

    public function open(Portal $portal): void
    {
        $this->currentDom = "<html><body data-portal='{$portal->slug}'><!-- mock --></body></html>";
        $this->callCount = 0;
    }

    public function close(): void
    {
        $this->currentDom = null;
        $this->lastScreenshot = null;
    }

    public function snapshotDom(): string
    {
        return $this->currentDom ?? '<html></html>';
    }

    public function lastScreenshotPath(): ?string
    {
        return $this->lastScreenshot;
    }

    public function elementExists(string $selector): bool
    {
        // TODO: Real call:
        //   return $this->ws->call('page.locator.count', ['selector' => $selector]) > 0;
        return $selector !== ''
            && !str_contains($selector, '__missing__');
    }

    /**
     * Execute one step. Throws on failure — the executor classifies the
     * throw and decides retry vs escalate.
     *
     * @param  array<string, mixed>  $step
     */
    public function execute(array $step): void
    {
        $this->callCount++;

        // Synthetic failures so the retry path is exercised in dev.
        if (config('ai.vision_driver') === 'mock' && $this->callCount % 6 === 0) {
            $this->raiseSyntheticFailure();
        }

        // TODO: Real implementation:
        //   match ($step['action']) {
        //     'navigate' => $this->ws->call('page.goto',  ['url'      => $step['value']['url']]),
        //     'click'    => $this->ws->call('page.click', ['selector' => $step['selector']]),
        //     'type'     => $this->ws->call('page.fill',  ['selector' => $step['selector'], 'text' => $this->resolveValue($step['value'])]),
        //     ...
        //   };
    }

    private function raiseSyntheticFailure(): never
    {
        $cases = [
            fn () => throw new \RuntimeException('No element matches selector'),
            fn () => throw new \RuntimeException('429 Too Many Requests'),
            fn () => throw new \RuntimeException('Modal-backdrop present, role="dialog" intercepting clicks'),
        ];
        $cases[array_rand($cases)]();
    }
}
