<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SubmitPurchaseOrderRequest;
use App\Http\Resources\PurchaseOrderResource;
use App\Models\PurchaseOrder;
use App\Services\Orchestrator\OrchestratorEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class PurchaseOrderController extends Controller
{
    public function __construct(
        private readonly OrchestratorEngine $orchestrator,
    ) {}

    /**
     * Submit a purchase order for processing. Idempotent on
     * (tenant_id, external_id) — a retry from the customer's ERP
     * returns the existing PO without double-booking work.
     *
     * Returns 201 on first submission, 200 on idempotent replay.
     */
    public function submit(SubmitPurchaseOrderRequest $request): JsonResponse
    {
        $portal = $request->resolvePortal();
        $externalId = $request->string('external_id')->value();

        [$po, $created] = DB::transaction(function () use ($request, $portal, $externalId): array {
            $existing = PurchaseOrder::query()
                ->where('tenant_id', $request->user()->tenant_id)
                ->where('external_id', $externalId)
                ->first();

            if ($existing !== null) {
                return [$existing, false];
            }

            $po = PurchaseOrder::create([
                'tenant_id'   => $request->user()->tenant_id,
                'portal_id'   => $portal->id,
                'external_id' => $externalId,
                'payload'     => $request->array('payload'),
                'amount_gbp'  => $request->float('amount_gbp'),
                'required_by' => $request->input('required_by'),
                'priority'    => $request->input('priority', 'normal'),
            ]);

            return [$po, true];
        });

        // Only dispatch on first creation. Idempotent replays must not
        // queue a second run.
        if ($created) {
            $this->orchestrator->dispatch($po);
        }

        return (new PurchaseOrderResource($po))
            ->response()
            ->setStatusCode($created ? 201 : 200);
    }
}
