<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class StoreSaleRequest extends StoreBillRequest
{
    public function rules(): array
    {
        $tenantId = (int) ($this->user()?->tenant_id ?? 0);

        return array_merge(
            $this->commonRules($tenantId),
            $this->itemRules($tenantId, ['item', 'general']),
            [
                'restaurant_table_id' => ['nullable', 'integer', Rule::exists('restaurant_tables', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId))],
                'restaurant_order_ids' => ['nullable', 'array'],
                'restaurant_order_ids.*' => ['required', 'integer', Rule::exists('restaurant_orders', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId))],
            ],
        );
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'restaurant_order_ids' => collect($this->input('restaurant_order_ids', []))
                ->map(fn ($orderId) => filled($orderId) ? (int) $orderId : null)
                ->filter(fn ($orderId) => filled($orderId))
                ->unique()
                ->values()
                ->all(),
            'restaurant_table_id' => filled($this->input('restaurant_table_id'))
                ? (int) $this->input('restaurant_table_id')
                : null,
        ]);

        parent::prepareForValidation();
    }
}
