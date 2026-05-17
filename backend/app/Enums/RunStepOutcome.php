<?php

declare(strict_types=1);

namespace App\Enums;

enum RunStepOutcome: string
{
    case Success    = 'success';
    case Retried    = 'retried';
    case Recovered  = 'recovered';   // exception, but handled in-band
    case Escalated  = 'escalated';
    case Skipped    = 'skipped';
}
