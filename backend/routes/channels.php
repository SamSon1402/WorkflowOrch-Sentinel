<?php

declare(strict_types=1);

use App\Models\Run;
use App\Models\Portal;
use Illuminate\Support\Facades\Broadcast;

/*
| Run channel — owner-scoped. Tenant-scoped portal channel for control
| tower views that watch a single portal across all runs.
*/

Broadcast::channel('run.{runId}', function ($user, string $runId): bool {
    return Run::query()
        ->whereKey($runId)
        ->where('tenant_id', $user->tenant_id)
        ->exists();
});

Broadcast::channel('portal.{portalId}', function ($user, string $portalId): bool {
    return Portal::query()
        ->whereKey($portalId)
        ->where('tenant_id', $user->tenant_id)
        ->exists();
});
