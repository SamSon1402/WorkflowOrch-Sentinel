<?php

declare(strict_types=1);

namespace App\Enums;

enum RunStatus: string
{
    case Queued    = 'queued';
    case Running   = 'running';
    case Retrying  = 'retrying';
    case Blocked   = 'blocked';   // escalated to humans
    case Success   = 'success';
    case Failed    = 'failed';
    case Cancelled = 'cancelled'; // manually killed

    /**
     * Centralised state machine. Anywhere that mutates Run.status goes
     * through Run::transitionTo() which calls this — keeps illegal
     * transitions out of the system at the type level.
     */
    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::Queued    => in_array($target, [self::Running, self::Cancelled], true),
            self::Running   => in_array($target, [self::Retrying, self::Blocked, self::Success, self::Failed, self::Cancelled], true),
            self::Retrying  => in_array($target, [self::Running, self::Blocked, self::Failed, self::Cancelled], true),
            self::Blocked   => in_array($target, [self::Retrying, self::Cancelled, self::Failed], true),  // human resumes or kills
            self::Success, self::Failed, self::Cancelled => false,
        };
    }

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Success, self::Failed, self::Cancelled => true,
            default => false,
        };
    }

    public function needsHumanAttention(): bool
    {
        return $this === self::Blocked;
    }
}
