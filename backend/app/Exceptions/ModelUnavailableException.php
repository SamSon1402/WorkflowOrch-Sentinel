<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Raised by ModelRouter when the budget is exhausted and there's no
 * cheaper tier to fall back to. The executor treats this as a hard
 * escalation — we can't safely continue without model help.
 */
final class ModelUnavailableException extends \RuntimeException {}
