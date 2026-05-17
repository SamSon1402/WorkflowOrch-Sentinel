<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The exception taxonomy. Each type maps to a single canonical handler
 * in RetryPolicy — adding a new type is a coordinated change across
 * the classifier, the retry policy config, and (sometimes) the recovery
 * planner. Centralising it here makes that contract explicit.
 */
enum ExceptionType: string
{
    case Captcha       = 'captcha';
    case LoginExpired  = 'login_expired';
    case PopupModal    = 'popup_modal';
    case RateLimit     = 'rate_limit';
    case LayoutDrift   = 'layout_drift';
    case Network       = 'network';
    case UnknownDom    = 'unknown_dom';   // we don't know what we're looking at

    /**
     * Whether the run can attempt recovery in-band, or whether this
     * needs to go to a human. Pulled from config so ops can flip a
     * type's policy without a deploy.
     */
    public function defaultMode(): string
    {
        return (string) config("orchestrator.retry.{$this->value}.mode", 'escalated');
    }

    public function isAutoRecoverable(): bool
    {
        return $this->defaultMode() === 'auto';
    }

    public function label(): string
    {
        return match ($this) {
            self::Captcha      => 'Captcha challenge',
            self::LoginExpired => 'Session expired',
            self::PopupModal   => 'Popup or modal',
            self::RateLimit    => 'Rate limited',
            self::LayoutDrift  => 'Layout drift',
            self::Network      => 'Network error',
            self::UnknownDom   => 'Unknown DOM state',
        };
    }
}
