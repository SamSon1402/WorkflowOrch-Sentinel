<?php

declare(strict_types=1);

namespace App\Enums;

enum PortalStatus: string
{
    case Healthy   = 'healthy';
    case Degraded  = 'degraded';   // some failures, still dispatching
    case CircuitOpen = 'circuit_open'; // breaker tripped, blocking dispatch
    case HalfOpen  = 'half_open';  // probing
    case Disabled  = 'disabled';   // manually paused

    /**
     * Can the orchestrator dispatch new runs to this portal right now?
     * Disabled and CircuitOpen both say no — for different reasons, but
     * the gate decision is the same.
     */
    public function acceptsDispatch(): bool
    {
        return match ($this) {
            self::Healthy, self::Degraded, self::HalfOpen => true,
            self::CircuitOpen, self::Disabled            => false,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Healthy     => 'Healthy',
            self::Degraded    => 'Degraded',
            self::CircuitOpen => 'Circuit Open',
            self::HalfOpen    => 'Probing',
            self::Disabled    => 'Disabled',
        };
    }
}
