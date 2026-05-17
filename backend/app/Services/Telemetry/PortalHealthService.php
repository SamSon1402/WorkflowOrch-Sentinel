<?php

declare(strict_types=1);

namespace App\Services\Telemetry;

use App\Models\Portal;
use App\Models\Run;
use App\Models\RunException;
use App\Services\Orchestrator\PortalCircuitBreaker;
use Illuminate\Support\Facades\DB;

/**
 * Per-portal health snapshot for the control tower. Reads are cheap
 * and frequent (the UI polls these); writes go through the circuit
 * breaker. Kept read-only here.
 */
final class PortalHealthService
{
    public function __construct(
        private readonly PortalCircuitBreaker $breaker,
        private readonly CostTracker $costs,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function snapshot(Portal $portal): array
    {
        $cb       = $this->breaker->snapshot($portal);
        $cost     = $this->costs->portalRollup($portal->id);
        $window   = now()->subDay();

        $runs = Run::query()
            ->where('portal_id', $portal->id)
            ->where('created_at', '>=', $window)
            ->selectRaw('status, COUNT(*) AS c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $total      = (int) $runs->sum();
        $successful = (int) ($runs['success'] ?? 0);

        $exceptionMix = RunException::query()
            ->whereHas('run', fn ($q) => $q->where('portal_id', $portal->id))
            ->where('created_at', '>=', $window)
            ->select('type', DB::raw('COUNT(*) AS c'))
            ->groupBy('type')
            ->pluck('c', 'type');

        return [
            'portal'        => ['id' => $portal->id, 'slug' => $portal->slug, 'name' => $portal->name],
            'status'        => $portal->status->value,
            'circuit'       => $cb,
            'drift_score'   => $portal->current_drift_score,
            'window'        => ['since' => $window->toIso8601String(), 'duration' => '24h'],
            'runs_24h'      => [
                'total'        => $total,
                'success'      => $successful,
                'success_rate' => $total > 0 ? round(($successful / $total) * 100, 1) : 0.0,
                'by_status'    => $runs,
            ],
            'exceptions_24h' => $exceptionMix,
            'cost_24h'       => $cost,
            'last_success_at' => $portal->last_success_at?->toIso8601String(),
        ];
    }
}
