<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePortalRequest;
use App\Http\Resources\PortalResource;
use App\Models\Portal;
use App\Services\Telemetry\PortalHealthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Crypt;

final class PortalController extends Controller
{
    public function __construct(
        private readonly PortalHealthService $health,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $portals = Portal::query()
            ->where('tenant_id', $request->user()->tenant_id)
            ->orderBy('slug')
            ->paginate(perPage: 50);

        return PortalResource::collection($portals);
    }

    public function store(StorePortalRequest $request): PortalResource
    {
        $portal = Portal::create([
            'tenant_id'              => $request->user()->tenant_id,
            'slug'                   => $request->string('slug')->value(),
            'name'                   => $request->string('name')->value(),
            'base_url'               => $request->string('base_url')->value(),
            'template_workflow_id'   => $request->input('template_workflow_id'),
            'max_concurrent'         => $request->input('max_concurrent'),
            'max_retries'            => $request->input('max_retries'),
            'rate_limit_per_minute'  => $request->input('rate_limit_per_minute'),
            'credentials_encrypted'  => $this->encryptCredentials((array) $request->input('credentials', [])),
        ]);

        return new PortalResource($portal);
    }

    public function show(Portal $portal): PortalResource
    {
        $this->authorize('view', $portal);
        return new PortalResource($portal);
    }

    /**
     * Drift score, success rate, recent exceptions — the per-portal
     * snapshot the control tower renders top-of-card.
     */
    public function health(Portal $portal): JsonResponse
    {
        $this->authorize('view', $portal);
        return response()->json($this->health->snapshot($portal));
    }

    /**
     * @param  array<string, string>  $plain
     * @return array<string, string>
     */
    private function encryptCredentials(array $plain): array
    {
        return array_map(static fn (string $v) => Crypt::encryptString($v), $plain);
    }
}
