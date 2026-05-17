<?php

declare(strict_types=1);

namespace App\Services\Orchestrator;

use App\Enums\RunStatus;
use App\Jobs\ExecuteRunJob;
use App\Models\PurchaseOrder;
use App\Models\Run;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Top-level dispatcher. The intake controller calls `dispatch()`, this
 * class:
 *   1. Resolves the workflow template for the PO's portal
 *   2. Checks the portal's circuit breaker (rejects if open)
 *   3. Snapshots the workflow into a Run (decouples runtime from edits)
 *   4. Dispatches ExecuteRunJob to the portal-specific queue
 *
 * No business logic lives in the controller — it just collects input
 * and hands it off here.
 */
final class OrchestratorEngine
{
    public function __construct(
        private readonly PortalCircuitBreaker $breaker,
        private readonly WorkflowTemplateResolver $templates,
    ) {}

    public function dispatch(PurchaseOrder $po): Run
    {
        $portal = $po->portal;

        // Refuse fast if the breaker is open. The exception is caught
        // upstream and the PO is parked rather than queued. (Alternative
        // design: queue with a future-dated delay. Picked the refuse-fast
        // path because parked POs are visible in the control tower,
        // delayed jobs aren't.)
        $this->breaker->gate($portal);

        $template = $this->templates->resolveFor($portal);

        $run = DB::transaction(function () use ($po, $portal, $template): Run {
            return Run::create([
                'tenant_id'         => $po->tenant_id,
                'purchase_order_id' => $po->id,
                'portal_id'         => $portal->id,
                'status'            => RunStatus::Queued,
                'attempt'           => 1,
                'workflow_snapshot' => $template,
                'total_steps'       => count($template['steps'] ?? []),
            ]);
        });

        ExecuteRunJob::dispatch($run)
            ->onQueue($portal->queueName());

        Log::info('Run dispatched', [
            'run_id'    => $run->id,
            'portal'    => $portal->slug,
            'queue'     => $portal->queueName(),
            'po_id'     => $po->id,
        ]);

        return $run;
    }
}
