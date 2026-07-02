<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProcurementUpdatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'notices' => ['required', 'array', 'min:1'],
            'notices.*.source_key' => ['required', 'string', 'max:100'],
            'notices.*.municipality_name' => ['required', 'string', 'max:255'],
            'notices.*.title' => ['required', 'string', 'max:255'],
            'notices.*.published_on' => ['nullable', 'date_format:Y-m-d'],
            'notices.*.notice_url' => ['required', 'url'],
            'notices.*.document_url' => ['nullable', 'url'],
            'notices.*.excerpt' => ['nullable', 'string'],
            'notices.*.raw_payload' => ['nullable', 'array'],
        ];
    }
}
