<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorePortalRequest extends FormRequest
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
            'slug'     => [
                'required',
                'string',
                'max:64',
                'regex:/^[a-z0-9_-]+$/',
                Rule::unique('portals', 'slug')->where('tenant_id', $this->user()->tenant_id),
            ],
            'name'     => ['required', 'string', 'max:160'],
            'base_url' => ['required', 'url', 'max:255'],
            'template_workflow_id'  => ['nullable', 'ulid'],
            'max_concurrent'        => ['nullable', 'integer', 'min:1', 'max:32'],
            'max_retries'           => ['nullable', 'integer', 'min:0', 'max:10'],
            'rate_limit_per_minute' => ['nullable', 'integer', 'min:1', 'max:600'],
            'credentials'           => ['nullable', 'array'],
            'credentials.*'         => ['string'],
        ];
    }
}
