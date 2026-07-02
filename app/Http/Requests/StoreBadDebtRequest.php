<?php

namespace App\Http\Requests;

use App\Helpers\DateHelper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreBadDebtRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'date_bs' => $this->filled('date_bs') ? trim((string) $this->input('date_bs')) : null,
            'notes' => $this->filled('notes') ? trim((string) $this->input('notes')) : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'date_bs' => ['nullable', 'regex:/^\d{4}-\d{2}-\d{2}$/'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! filled($this->input('date_bs'))) {
                return;
            }

            try {
                DateHelper::normalizeBsDate((string) $this->input('date_bs'));
            } catch (\Throwable $exception) {
                $validator->errors()->add('date_bs', $exception->getMessage());
            }
        });
    }
}
