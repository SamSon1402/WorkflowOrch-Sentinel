<?php

declare(strict_types=1);

namespace App\Enums;

enum ModelTier: string
{
    case HaikuVision = 'haiku_vision';
    case Sonnet      = 'sonnet';
    case Opus        = 'opus';
    case LocalSlm    = 'local_slm';

    public function downgrade(): ?self
    {
        return match ($this) {
            self::Opus        => self::Sonnet,
            self::Sonnet      => self::HaikuVision,
            self::HaikuVision => self::LocalSlm,
            self::LocalSlm    => null,
        };
    }

    public function configKey(): string
    {
        return "ai.tiers.{$this->value}";
    }
}
