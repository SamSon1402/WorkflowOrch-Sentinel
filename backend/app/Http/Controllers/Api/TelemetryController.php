<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\RunStatus;
use App\Http\Controllers\Controller;
use App\Models\Run;
use App\Models\RunException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TelemetryController extends Controller
{
    /**
     * Cost rollup — per portal, per model tier, for the selected window.
     * Caller passes `?since=2026-05-01T00:00:00Z` (defaults to last 24h).
     */
    public function costs(Request $request): JsonResponse
    {
        $since = $request->date('since', tz: 'UTC') ?? now()->subDay();

        $byPortal = Run::query()
            ->select('portal_id', DB::raw('SUM(cost_usd) AS spend'), DB::raw('COUNT(*) AS runs'))
            ->where('tenant_id', $request->user()->tenant_id)
            ->where('created_at', '>=', $since)
            ->groupBy('portal_id')
            ->get();

        $totalSpend = (float) $byPortal->sum('spend');

        return response()->json([
            'since'         => $since->toIso8601String(),
            'total_usd'     => round($totalSpend, 4),
            'total_runs'    => (int) $byPortal->sum('runs'),
            'avg_per_run'   => $byPortal->sum('runs') > 0
                ? round($totalSpend / (int) $byPortal->sum('runs'), 4)
                : 0,
            'by_portal'     => $byPortal->map(fn ($r) => [
                'portal_id'   => $r->portal_id,
                'runs'        => (int) $r->runs,
                'spend_usd'   => round((float) $r->spend, 4),
            ]),
        ]);
    }

    /**
     * Success-rate breakdown by portal and by exception type. The two
     * numbers ops care about most: "are runs succeeding?" and "what's
     * blocking them when they don't?"
     */
    public function runs(Request $request): JsonResponse
    {
        $since = $request->date('since', tz: 'UTC') ?? now()->subDay();
        $tenantId = $request->user()->tenant_id;

        $byStatus = Run::query()
            ->select('status', DB::raw('COUNT(*) AS count'))
            ->where('tenant_id', $tenantId)
            ->where('created_at', '>=', $since)
            ->groupBy('status')
            ->pluck('count', 'status');

        $total = (int) $byStatus->sum();
        $succeeded = (int) ($byStatus[RunStatus::Success->value] ?? 0);

        $exceptions = RunException::query()
            ->select('type', DB::raw('COUNT(*) AS count'), DB::raw('SUM(auto_recovered::int) AS recovered'))
            ->whereHas('run', fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('created_at', '>=', $since)
            ->groupBy('type')
            ->get();

        return response()->json([
            'since' => $since->toIso8601String(),
            'totals' => [
                'runs'           => $total,
                'success'        => $succeeded,
                'success_rate'   => $total > 0 ? round(($succeeded / $total) * 100, 1) : 0.0,
            ],
            'by_status' => $byStatus,
            'exceptions' => $exceptions->map(fn ($e) => [
                'type'            => $e->type,
                'count'           => (int) $e->count,
                'auto_recovered'  => (int) $e->recovered,
            ]),
        ]);
    }
}
