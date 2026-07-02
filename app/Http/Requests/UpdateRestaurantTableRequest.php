<?php

namespace App\Http\Requests;

use App\Models\RestaurantTable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRestaurantTableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => filled($this->input('name')) ? trim((string) $this->input('name')) : null,
            'code' => filled($this->input('code')) ? trim((string) $this->input('code')) : null,
        ]);
    }

    public function rules(): array
    {
        /** @var RestaurantTable $restaurantTable */
        $restaurantTable = $this->route('restaurantTable');
        $tenantId = (int) ($this->user()?->tenant_id ?? 0);

        return [
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('restaurant_tables', 'name')
                    ->ignore($restaurantTable->id)
                    ->where(fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
            'code' => [
                'nullable',
                'string',
                'max:60',
                Rule::unique('restaurant_tables', 'code')
                    ->ignore($restaurantTable->id)
                    ->where(fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
        ];
    }
}
