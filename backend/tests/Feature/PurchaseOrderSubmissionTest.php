<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PortalStatus;
use App\Jobs\ExecuteRunJob;
use App\Models\Portal;
use App\Models\PurchaseOrder;
use App\Models\Run;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class PurchaseOrderSubmissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_tenant_can_submit_a_po_and_orchestrator_dispatches_a_run(): void
    {
        Bus::fake();

        $user   = User::factory()->create();
        $portal = Portal::factory()
            ->for($user->tenant, 'tenant')
            ->state(['slug' => 'brammer', 'status' => PortalStatus::Healthy])
            ->create();

        Sanctum::actingAs($user, ['*']);

        $response = $this->postJson('/api/v1/intake/purchase-orders', [
            'external_id' => 'ERP-PO-2026-04471',
            'portal_slug' => 'brammer',
            'payload'     => ['lines' => [['sku' => 'ACM-7821-XR', 'qty' => 48]]],
            'amount_gbp'  => 1240.00,
            'priority'    => 'normal',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['data' => ['id', 'external_id', 'portal_id', 'amount_gbp']]);

        $po = PurchaseOrder::query()->latest()->first();
        $this->assertSame('ERP-PO-2026-04471', $po->external_id);
        $this->assertSame($portal->id, $po->portal_id);

        $run = Run::query()->where('purchase_order_id', $po->id)->first();
        $this->assertNotNull($run, 'A run should have been created by the orchestrator');

        // The job must be dispatched to the portal-specific queue, not
        // a generic one — that's the failure-isolation guarantee.
        Bus::assertDispatched(
            ExecuteRunJob::class,
            fn ($job) => $job->run->id === $run->id
                && $job->queue === "portal:{$portal->slug}",
        );
    }

    public function test_idempotent_resubmit_returns_existing_po_and_does_not_dispatch_again(): void
    {
        Bus::fake();

        $user   = User::factory()->create();
        Portal::factory()->for($user->tenant, 'tenant')->state(['slug' => 'brammer'])->create();
        Sanctum::actingAs($user, ['*']);

        $payload = [
            'external_id' => 'ERP-PO-2026-04471',
            'portal_slug' => 'brammer',
            'payload'     => ['lines' => [['sku' => 'ACM-7821-XR', 'qty' => 48]]],
            'amount_gbp'  => 1240.00,
        ];

        // First call: created
        $first = $this->postJson('/api/v1/intake/purchase-orders', $payload);
        $first->assertCreated();

        // Second call (same external_id): OK, no dispatch
        Bus::fake();
        $second = $this->postJson('/api/v1/intake/purchase-orders', $payload);
        $second->assertOk();

        $this->assertSame(
            $first->json('data.id'),
            $second->json('data.id'),
            'Idempotent replay should return the same PO id',
        );
        Bus::assertNotDispatched(ExecuteRunJob::class);
        $this->assertSame(1, PurchaseOrder::query()->count());
    }

    public function test_unsupported_portal_slug_is_rejected_with_validation_error(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        $response = $this->postJson('/api/v1/intake/purchase-orders', [
            'external_id' => 'X-1',
            'portal_slug' => 'does-not-exist',
            'payload'     => ['lines' => [['sku' => 'A', 'qty' => 1]]],
            'amount_gbp'  => 10,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['portal_slug']);
    }
}
