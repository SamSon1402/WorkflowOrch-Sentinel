<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Thrown by PortalCircuitBreaker::gate() when the circuit is open.
 * OrchestratorEngine catches this and parks the PO without dispatching.
 */
final class PortalCircuitOpenException extends \RuntimeException {}
