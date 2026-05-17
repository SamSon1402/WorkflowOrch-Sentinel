<?php

declare(strict_types=1);

namespace App\Services\Orchestrator;

use App\Enums\PortalStatus;
use App\Exceptions\PortalCircuitOpenException;
use App\Models\Portal;
use Illuminate\Support\Facades\Redis;

/**
 * Per-portal circuit breaker. Closed → Open → HalfOpen → Closed.
 *
 *   Closed:    requests flow normally
 *   Open:      requests are rejected until cooldown elapses
 *   HalfOpen:  a limited number of probes are allowed; on success → Closed,
 *              on any failure → back to Open with reset cooldown
 *
 * State lives in Redis (keys: cb:{portal_id}:state, cb:{portal_id}:fails,
 * cb:{portal_id}:probes) so multiple workers see the same view. The
 * Portal row's `status` column is the eventually-consistent snapshot
 * that UIs render — the Redis state is the source of truth for dispatch
 * decisions.
 */
final class PortalCircuitBreaker
{
    public function __construct(
        private readonly int $failureThreshold,
        private readonly int $openSeconds,
        private readonly int $halfOpenProbes,
    ) {}

    /**
     * Throws if the portal is not accepting traffic right now. Call this
     * before dispatching a run — never call the portal without it.
     */
    public function gate(Portal $portal): void
    {
        $state = $this->readState($portal);

        if ($state === 'open') {
            $openedAt = (int) (Redis::get($this->key($portal, 'opened_at')) ?? 0);
            if ((time() - $openedAt) >= $this->openSeconds) {
                $this->moveToHalfOpen($portal);
            } else {
                throw new PortalCircuitOpenException(
                    "Portal {$portal->slug} circuit is open. Cools down at " .
                    date('H:i:s', $openedAt + $this->openSeconds) . '.'
                );
            }
        }
        // closed and half_open both let traffic through.
    }

    /**
     * Reset counters and (if we were in HalfOpen) close the circuit
     * after enough successful probes.
     */
    public function recordSuccess(Portal $portal): void
    {
        Redis::del($this->key($portal, 'fails'));

        if ($this->readState($portal) === 'half_open') {
            $probesOk = (int) Redis::incr($this->key($portal, 'probes'));
            if ($probesOk >= $this->halfOpenProbes) {
                $this->closeCircuit($portal);
            }
        } else {
            $this->updatePortalSnapshot($portal, PortalStatus::Healthy);
        }
    }

    /**
     * One failure. If we cross the threshold, open the circuit. If we
     * fail during HalfOpen probing, re-open immediately with a fresh
     * cooldown.
     */
    public function recordFailure(Portal $portal): void
    {
        $state = $this->readState($portal);

        if ($state === 'half_open') {
            $this->openCircuit($portal);
            return;
        }

        $fails = (int) Redis::incr($this->key($portal, 'fails'));

        if ($fails >= $this->failureThreshold) {
            $this->openCircuit($portal);
        } else {
            $this->updatePortalSnapshot($portal, PortalStatus::Degraded);
        }
    }

    /**
     * Snapshot for monitoring / UI. Not used for dispatch decisions —
     * `gate()` reads the canonical Redis state.
     *
     * @return array{state: string, fails: int, opened_at: int|null}
     */
    public function snapshot(Portal $portal): array
    {
        return [
            'state'     => $this->readState($portal),
            'fails'     => (int) (Redis::get($this->key($portal, 'fails')) ?? 0),
            'opened_at' => Redis::get($this->key($portal, 'opened_at'))
                ? (int) Redis::get($this->key($portal, 'opened_at'))
                : null,
        ];
    }

    private function readState(Portal $portal): string
    {
        return (string) (Redis::get($this->key($portal, 'state')) ?? 'closed');
    }

    private function openCircuit(Portal $portal): void
    {
        Redis::set($this->key($portal, 'state'), 'open');
        Redis::set($this->key($portal, 'opened_at'), time());
        Redis::del($this->key($portal, 'probes'));
        $this->updatePortalSnapshot($portal, PortalStatus::CircuitOpen);
    }

    private function moveToHalfOpen(Portal $portal): void
    {
        Redis::set($this->key($portal, 'state'), 'half_open');
        Redis::del($this->key($portal, 'probes'));
        $this->updatePortalSnapshot($portal, PortalStatus::HalfOpen);
    }

    private function closeCircuit(Portal $portal): void
    {
        Redis::set($this->key($portal, 'state'), 'closed');
        Redis::del($this->key($portal, 'fails'));
        Redis::del($this->key($portal, 'probes'));
        Redis::del($this->key($portal, 'opened_at'));
        $this->updatePortalSnapshot($portal, PortalStatus::Healthy);
    }

    private function updatePortalSnapshot(Portal $portal, PortalStatus $status): void
    {
        // Eventually-consistent — the Redis state is authoritative.
        // We update the row so dashboards have something to render.
        $portal->forceFill(['status' => $status])->save();
    }

    private function key(Portal $portal, string $suffix): string
    {
        return "cb:{$portal->id}:{$suffix}";
    }
}
