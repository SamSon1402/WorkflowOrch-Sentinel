<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Raised when a run is killed mid-flight by an operator (via the
 * /runs/{id}/cancel endpoint, not yet wired) or by an admin override.
 * Distinct from RunBlockedException — that one is internal to the
 * executor; this one is a domain-level event.
 */
final class RunAbortedException extends \RuntimeException {}
