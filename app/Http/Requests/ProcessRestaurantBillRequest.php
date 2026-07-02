<?php

namespace App\Http\Requests;

use App\Models\RestaurantCustomer;
use App\Models\RestaurantOrder;
use App\Models\RestaurantTable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProcessRestaurantBillRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $tenantId = (int) ($this->user()?->tenant_id ?? 0);

        return [
            'party_id' => ['required', 'integer', Rule::exists('parties', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId))],
            'tip_amount' => ['nullable', 'numeric', 'min:0'],
            'payments' => ['nullable', 'array'],
            'payments.*.account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId))],
            'payments.*.amount' => ['nullable', 'numeric', 'min:0.01'],
            'payments.*.cheque_number' => ['nullable', 'string', 'max:50'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $payments = $this->input('payments', []);
        if (! is_array($payments)) {
            $payments = [];
        }

        if ($payments === []) {
            $legacyPayment = $this->input('payment', []);
            if (is_array($legacyPayment) && $legacyPayment !== []) {
                $payments = [$legacyPayment];
            }
        }

        $this->merge([
            'tip_amount' => filled($this->input('tip_amount')) ? $this->input('tip_amount') : 0,
            'payments' => collect($payments)
                ->map(fn ($payment) => $this->normalizePaymentRow($payment))
                ->filter(fn (array $payment) => filled($payment['account_id']) || filled($payment['amount']) || filled($payment['cheque_number']))
                ->values()
                ->all(),
        ]);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $payments = $this->validatedPaymentsInput();
            $context = 'context';
            $model = $this->route('restaurantTable');

            if ($model instanceof RestaurantTable) {
                $context = 'table';
            } else {
                $model = $this->route('restaurantCustomer');
                if ($model instanceof RestaurantCustomer) {
                    $context = 'customer';
                }
            }

            $activeOrderCount = ($model instanceof RestaurantTable || $model instanceof RestaurantCustomer)
                ? $model->orders()
                    ->whereNotIn('status', [
                        RestaurantOrder::STATUS_CANCELLED,
                        RestaurantOrder::STATUS_PROCESSED,
                    ])
                    ->count()
                : 0;
            $tipAmount = is_numeric($this->input('tip_amount')) ? (float) $this->input('tip_amount') : 0.0;

            if ($activeOrderCount === 0) {
                $validator->errors()->add('orders', "This {$context} has no billable orders.");
            }

            foreach ($payments as $index => $payment) {
                $hasAccount = filled($payment['account_id'] ?? null);
                $hasAmount = filled($payment['amount'] ?? null);
                $hasReference = filled($payment['cheque_number'] ?? null);

                if (! $hasAccount && ! $hasAmount && ! $hasReference) {
                    continue;
                }

                if (! $hasAccount) {
                    $validator->errors()->add("payments.$index.account_id", 'The payment account field is required when an amount or reference is entered.');
                }

                if (! $hasAmount) {
                    $validator->errors()->add("payments.$index.amount", 'The payment amount field is required when a payment method is used.');
                }
            }

            if ($tipAmount < 0) {
                $validator->errors()->add('tip_amount', 'Tip amount cannot be negative.');
            }
        });
    }

    public function validatedPaymentsInput(): array
    {
        $payments = $this->input('payments', []);

        return is_array($payments) ? $payments : [];
    }

    private function normalizePaymentRow(mixed $payment): array
    {
        $payment = is_array($payment) ? $payment : [];
        $amount = $payment['amount'] ?? null;
        $chequeNumber = $payment['cheque_number'] ?? null;

        return [
            'account_id' => filled($payment['account_id'] ?? null) ? (int) $payment['account_id'] : null,
            'amount' => filled($amount) ? $amount : null,
            'cheque_number' => filled($chequeNumber) ? trim((string) $chequeNumber) : null,
        ];
    }
}
