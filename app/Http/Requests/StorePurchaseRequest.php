<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class StorePurchaseRequest extends StoreBillRequest
{
    public function rules(): array
    {
        $tenantId = (int) ($this->user()?->tenant_id ?? 0);

        return array_merge(
            $this->commonRules($tenantId),
            $this->itemRules($tenantId, ['item', 'general', 'expense']),
            [
                'items.*.expense_category_id' => ['nullable', 'integer', Rule::exists('expense_categories', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId))],
            ],
        );
    }
}
