<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\RunStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\RunResource;
use App\Jobs\ExecuteRunJob;
use App\Models\Run;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class RunController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $runs = Run::query()
            ->where('tenant_id', $request->user()->tenant_id)
            ->when($request->filled('status'),    fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('portal_id'), fn ($q) => $q->where('portal_id', $request->string('portal_id')))
            ->with(['portal:id,slug,name', 'purchaseOrder:id,external_id,amount_gbp'])
            ->latest()
            ->paginate(perPage: 30);

        return RunResource::collection($runs);
    }

    public function show(Run $run): RunResource
    {
        $this->authorize('view', $run);
        return new RunResource($run->load(['portal', 'purchaseOrder', 'events', 'exceptions']));
    }

    /**
     * Manual retry — for blocked runs that a human has unblocked, or
     * for failed runs the customer wants to try again.
     */
    public function retry(Run $run): JsonResponse
    {
        $this->authorize('update', $run);

        if (!in_array($run->status, [RunStatus::Failed, RunStatus::Blocked], true)) {
            return response()->json(['error' => 'Run is not in a retryable state'], 422);
        }

        $run->update([
            'attempt'         => $run->attempt + 1,
            'failure_reason'  => null,
        ]);
        $run->transitionTo(RunStatus::Queued);

        ExecuteRunJob::dispatch($run)->onQueue($run->portal->queueName());

        return response()->json(['id' => $run->id, 'status' => $run->fresh()->status->value]);
    }

    /**
     * Escalate manually — mark for human review even mid-flight. Mostly
     * used by the control tower when an operator spots something off.
     */
    public function escalate(Run $run): JsonResponse
    {
        $this->authorize('update', $run);

        $run->update(['failure_reason' => 'Manually escalated by operator']);
        $run->transitionTo(RunStatus::Blocked);

        return response()->json(['id' => $run->id, 'status' => $run->fresh()->status->value]);
    }
}
