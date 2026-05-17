<?php

declare(strict_types=1);

namespace App\Services\Telemetry;

use App\Models\Run;
use Illuminate\Support\Facades\Redis;

/**
 * Cost rollups. Per-run cost is already stored on the Run row by
 * RunExecutor (from ModelRouter::totalSpent()). This service maintains
 * the hot, real-time per-portal and per-tenant counters in Redis so
 * the control tower can render without scanning the runs table.
 *
 * Background job (`PersistTelemetryJob`, hourly) flushes these into a
 * daily aggregate table — sketched as TODO since the contract here is
 * what matters.
 */
final class CostTracker
{
    public function record(Run $run): void
    {
        $usd = (float) $run->cost_usd;
        if ($usd <= 0) return;

        $minute = floor(time() / 60) * 60;

        Redis::pipeline(function ($pipe) use ($run, $usd, $minute): void {
            // Per-portal running totals
            $pipe->hincrbyfloat("cost:portal:{$run->portal_id}", 'usd', $usd);
            $pipe->hincrby     ("cost:portal:{$run->portal_id}", 'runs', 1);
            // Per-tenant rolling 24h (sorted set of minute buckets)
            $pipe->zadd ("cost:tenant:{$run->tenant_id}:m", $minute, "{$minute}:{$usd}");
            $pipe->zremrangebyscore("cost:tenant:{$run->tenant_id}:m", '-inf', $minute - 86400);
        });
    }

    /**
     * @return array{usd: float, runs: int}
     */
    public function portalRollup(string $portalId): array
    {
        $data = Redis::hgetall("cost:portal:{$portalId}");
        return [
            'usd'  => (float) ($data['usd']  ?? 0),
            'runs' => (int)   ($data['runs'] ?? 0),
        ];
    }
}
