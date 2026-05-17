<?php

declare(strict_types=1);

namespace App\Services\Orchestrator;

use App\Models\Portal;

/**
 * Resolves the workflow snapshot to run against a portal. The real
 * implementation reads from the workflows table populated by
 * ScreenFlow-Replay (this repo's sibling project) or — when the portal
 * is in single-tenant custom mode — from a tenant-overridden version.
 *
 * Pulled out as its own service so OrchestratorEngine stays focused on
 * dispatching, and so we can mock this cleanly in tests.
 */
final class WorkflowTemplateResolver
{
    /**
     * @return array{steps: array<int, array<string, mixed>>, target_url: string|null}
     */
    public function resolveFor(Portal $portal): array
    {
        // TODO: Query the workflows table:
        //   Workflow::find($portal->template_workflow_id)
        //     ->load('steps')
        //     ->toExportPayload();
        //
        // The export shape is the one ScreenFlow-Replay's
        // WorkflowController::export() already produces, so the two
        // services share a contract.

        // Mock: a canonical 8-step PO submission flow.
        return [
            'target_url' => $portal->base_url,
            'steps' => [
                ['ordinal' => 1, 'action' => 'navigate', 'selector' => null,                 'value' => ['url' => $portal->base_url . '/login']],
                ['ordinal' => 2, 'action' => 'type',     'selector' => 'input[name="email"]',    'value' => ['from' => 'credentials.email']],
                ['ordinal' => 3, 'action' => 'type',     'selector' => 'input[name="password"]', 'value' => ['from' => 'credentials.password']],
                ['ordinal' => 4, 'action' => 'click',    'selector' => 'button[type="submit"]',  'value' => null],
                ['ordinal' => 5, 'action' => 'navigate', 'selector' => null,                 'value' => ['url' => $portal->base_url . '/orders/new']],
                ['ordinal' => 6, 'action' => 'type',     'selector' => 'input[name="sku"]',      'value' => ['from' => 'po.lines.0.sku']],
                ['ordinal' => 7, 'action' => 'type',     'selector' => 'input[name="qty"]',      'value' => ['from' => 'po.lines.0.qty']],
                ['ordinal' => 8, 'action' => 'click',    'selector' => 'button#submit-order',    'value' => null],
            ],
        ];
    }
}
