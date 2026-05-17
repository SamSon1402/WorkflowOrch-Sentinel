<?php

declare(strict_types=1);

namespace App\Services\Orchestrator;

use App\Enums\ExceptionType;
use App\Services\AI\ModelRouter;
use Throwable;

/**
 * Turns a raw failure (Throwable + DOM snapshot + last screenshot) into
 * one of the exception types in the taxonomy. The result drives the
 * retry policy.
 *
 * Two-stage strategy:
 *   1. Cheap heuristics on the exception message and DOM fingerprint
 *      (covers ~80% of real failures, ~0ms, $0 cost)
 *   2. Fallback to the LLM (haiku-vision) when heuristics return
 *      `unknown_dom`
 *
 * This split is deliberate: paying Sonnet/Opus to classify "Element
 * not found" is wasteful when a regex catches it.
 */
final class ExceptionClassifier
{
    public function __construct(
        private readonly ModelRouter $router,
    ) {}

    /**
     * @param  array{dom_snapshot?: string|null, screenshot_path?: string|null}  $context
     * @return array{type: ExceptionType, detail: string, evidence: array<string,mixed>}
     */
    public function classify(Throwable $e, array $context = []): array
    {
        $msg  = strtolower($e->getMessage());
        $dom  = strtolower($context['dom_snapshot'] ?? '');

        // Stage 1 — heuristics. Ordered most-specific-first.
        return match (true) {
            $this->looksLikeCaptcha($dom, $msg)      => $this->result(ExceptionType::Captcha,      'captcha_detected', $e, $context),
            $this->looksLikeLoginExpired($dom, $msg) => $this->result(ExceptionType::LoginExpired, 'session_expired_indicator', $e, $context),
            $this->looksLikeRateLimit($msg, $e)      => $this->result(ExceptionType::RateLimit,    'http_429_or_rate_limit_text', $e, $context),
            $this->looksLikePopupModal($dom)         => $this->result(ExceptionType::PopupModal,   'modal_in_foreground', $e, $context),
            $this->looksLikeNetwork($msg)            => $this->result(ExceptionType::Network,      'connection_or_timeout', $e, $context),
            $this->looksLikeDrift($msg)              => $this->result(ExceptionType::LayoutDrift,  'selector_no_match', $e, $context),

            // Stage 2 — LLM fallback. The vision model gets the
            // screenshot and decides what we're looking at.
            default => $this->classifyViaModel($e, $context),
        };
    }

    private function looksLikeCaptcha(string $dom, string $msg): bool
    {
        return str_contains($dom, 'recaptcha')
            || str_contains($dom, 'hcaptcha')
            || str_contains($dom, 'cf-challenge')
            || str_contains($msg, 'captcha');
    }

    private function looksLikeLoginExpired(string $dom, string $msg): bool
    {
        return str_contains($dom, 'session has expired')
            || str_contains($dom, 'please log in again')
            || str_contains($msg, 'unauthor')
            || str_contains($msg, '401');
    }

    private function looksLikeRateLimit(string $msg, Throwable $e): bool
    {
        return str_contains($msg, 'rate limit')
            || str_contains($msg, 'too many requests')
            || str_contains($msg, '429');
    }

    private function looksLikePopupModal(string $dom): bool
    {
        return str_contains($dom, 'role="dialog"')
            || str_contains($dom, 'modal-backdrop')
            || str_contains($dom, 'class="cookie-banner"');
    }

    private function looksLikeNetwork(string $msg): bool
    {
        return str_contains($msg, 'econnrefused')
            || str_contains($msg, 'timeout')
            || str_contains($msg, 'net::err');
    }

    private function looksLikeDrift(string $msg): bool
    {
        return str_contains($msg, 'no element matches')
            || str_contains($msg, 'selector did not resolve')
            || str_contains($msg, 'element not found');
    }

    /**
     * Last resort — ask the vision model to look at the screenshot and
     * categorise. Uses haiku-vision because it's cheap and the answer
     * space is small.
     *
     * @return array{type: ExceptionType, detail: string, evidence: array<string,mixed>}
     */
    private function classifyViaModel(Throwable $e, array $context): array
    {
        $tier = $this->router->tierFor('exception_categorise');

        // TODO: Real implementation calls Anthropic with the screenshot.
        // For the mock driver we just default to UnknownDom — which
        // correctly causes RetryPolicy to escalate, which is the safe
        // thing to do when we don't know.
        $this->router->recordCall($tier);

        return $this->result(ExceptionType::UnknownDom, 'model_could_not_categorise', $e, $context);
    }

    /**
     * @param  array<string,mixed>  $context
     * @return array{type: ExceptionType, detail: string, evidence: array<string,mixed>}
     */
    private function result(ExceptionType $type, string $tag, Throwable $e, array $context): array
    {
        return [
            'type'   => $type,
            'detail' => $e->getMessage(),
            'evidence' => [
                'tag'             => $tag,
                'exception_class' => $e::class,
                'has_screenshot'  => !empty($context['screenshot_path']),
            ],
        ];
    }
}
