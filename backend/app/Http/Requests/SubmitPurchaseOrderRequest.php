<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Portal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SubmitPurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // The tenant's own ID — uniqueness enforced per tenant so two
            // customers can't accidentally collide on the same external_id.
            'external_id'  => [
                'required',
                'string',
                'max:96',
            ],
            'portal_slug'  => [
                'required',
                'string',
                Rule::exists('portals', 'slug')->where('tenant_id', $this->user()->tenant_id),
            ],
            'payload'      => ['required', 'array'],
            'payload.lines' => ['required', 'array', 'min:1', 'max:500'],
            'payload.lines.*.sku' => ['required', 'string', 'max:64'],
            'payload.lines.*.qty' => ['required', 'integer', 'min:1'],
            'amount_gbp'   => ['required', 'numeric', 'min:0'],
            'required_by'  => ['nullable', 'date', 'after:today'],
            'priority'     => ['nullable', Rule::in(['low', 'normal', 'high', 'urgent'])],
        ];
    }

    public function resolvePortal(): Portal
    {
        return Portal::query()
            ->where('tenant_id', $this->user()->tenant_id)
            ->where('slug', $this->string('portal_slug')->value())
            ->firstOrFail();
    }
}
