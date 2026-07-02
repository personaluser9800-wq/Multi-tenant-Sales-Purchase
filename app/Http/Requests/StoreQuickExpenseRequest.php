<?php

namespace App\Http\Requests;

use App\Helpers\DateHelper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreQuickExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'description' => filled($this->input('description'))
                ? trim((string) $this->input('description'))
                : null,
            'cheque_number' => filled($this->input('cheque_number'))
                ? trim((string) $this->input('cheque_number'))
                : null,
        ]);
    }

    public function rules(): array
    {
        $tenantId = (int) ($this->user()?->tenant_id ?? 0);

        return [
            'date_bs' => ['required', 'regex:/^\d{4}-\d{2}-\d{2}$/'],
            'expense_category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId))],
            'description' => ['nullable', 'string', 'max:500'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId))],
            'cheque_number' => ['nullable', 'string', 'max:50'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            try {
                DateHelper::normalizeBsDate((string) $this->input('date_bs'));
            } catch (\Throwable $exception) {
                $validator->errors()->add('date_bs', $exception->getMessage());
            }
        });
    }
}
