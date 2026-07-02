<?php

namespace App\Http\Requests;

use App\Helpers\DateHelper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class StoreBillRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $payload = $this->all();

        $payload['items'] = collect($payload['items'] ?? [])
            ->map(fn ($item) => $this->normalizeItemPayload($item))
            ->filter(fn (array $item) => $this->hasAnyFilled($item, $this->itemFilterFields()))
            ->values()
            ->all();

        $draftItem = $this->normalizeItemPayload($payload['draft_item'] ?? []);
        if ($this->shouldMergeDraftItem($draftItem)) {
            $payload['items'][] = $draftItem;
        }

        $payload['payments'] = $this->normalizePayments($payload['payments'] ?? []);

        $this->replace($payload);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            try {
                DateHelper::normalizeBsDate((string) $this->input('date_bs'));
            } catch (\Throwable $exception) {
                $validator->errors()->add('date_bs', $exception->getMessage());
            }

            foreach ($this->input('items', []) as $index => $item) {
                $lineType = $item['line_type'] ?? null;
                $lineMessages = $this->lineTypeValidationMessages();

                if (isset($lineMessages[$lineType])) {
                    $field = $lineMessages[$lineType]['field'];

                    if (! filled($item[$field] ?? null)) {
                        $validator->errors()->add("items.$index.$field", $lineMessages[$lineType]['message']);
                    }
                }

                if (! filled($item['qty'] ?? null) || (float) ($item['qty'] ?? 0) <= 0) {
                    $validator->errors()->add("items.$index.qty", 'Quantity must be greater than zero.');
                }
            }
        });
    }

    protected function commonRules(int $tenantId): array
    {
        return [
            'party_id' => ['required', 'integer', Rule::exists('parties', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId))],
            'date_bs' => ['required', 'regex:/^\d{4}-\d{2}-\d{2}$/'],
            'items' => ['required', 'array', 'min:1'],
            'payments' => ['nullable', 'array'],
            'payments.*.account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId))],
            'payments.*.amount' => ['required', 'numeric', 'min:0.01'],
            'payments.*.cheque_number' => ['nullable', 'string', 'max:50'],
        ];
    }

    protected function itemRules(int $tenantId, array $lineTypes): array
    {
        return [
            'items.*.line_type' => ['required', Rule::in($lineTypes)],
            'items.*.item_id' => ['nullable', 'integer', Rule::exists('items', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId))],
            'items.*.description' => ['nullable', 'string'],
            'items.*.qty' => ['nullable', 'numeric', 'min:0.0001'],
            'items.*.rate' => ['required', 'numeric', 'min:0'],
        ];
    }

    private function itemFilterFields(): array
    {
        return ['item_id', 'description', 'expense_category_id', 'qty', 'rate'];
    }

    private function normalizeItemPayload(mixed $item): array
    {
        $item = is_array($item) ? $item : [];

        return [
            'line_type' => $item['line_type'] ?? 'general',
            'item_id' => $item['item_id'] ?? null,
            'description' => filled($item['description'] ?? null)
                ? trim((string) $item['description'])
                : null,
            'expense_category_id' => $item['expense_category_id'] ?? null,
            'qty' => $item['qty'] ?? null,
            'rate' => $item['rate'] ?? null,
        ];
    }

    private function normalizePayments(mixed $payments): array
    {
        return collect(is_array($payments) ? $payments : [])
            ->map(function ($payment) {
                $payment = is_array($payment) ? $payment : [];

                return [
                    'account_id' => $payment['account_id'] ?? null,
                    'amount' => $payment['amount'] ?? null,
                    'cheque_number' => filled($payment['cheque_number'] ?? null)
                        ? trim((string) $payment['cheque_number'])
                        : null,
                ];
            })
            ->filter(fn (array $payment) => filled($payment['account_id']) || filled($payment['amount']) || filled($payment['cheque_number']))
            ->values()
            ->all();
    }

    private function shouldMergeDraftItem(array $item): bool
    {
        if ((float) ($item['qty'] ?? 0) <= 0 || (float) ($item['rate'] ?? 0) <= 0) {
            return false;
        }

        $lineType = $item['line_type'] ?? 'general';
        $requiredField = $this->lineTypeValidationMessages()[$lineType]['field'] ?? 'description';

        return filled($item[$requiredField] ?? null);
    }

    private function hasAnyFilled(array $payload, array $fields): bool
    {
        foreach ($fields as $field) {
            if (filled($payload[$field] ?? null)) {
                return true;
            }
        }

        return false;
    }

    private function lineTypeValidationMessages(): array
    {
        return [
            'item' => ['field' => 'item_id', 'message' => 'Select an item for item lines.'],
            'general' => ['field' => 'description', 'message' => 'Description is required for general lines.'],
            'expense' => ['field' => 'expense_category_id', 'message' => 'Select an expense category for expense lines.'],
        ];
    }
}
