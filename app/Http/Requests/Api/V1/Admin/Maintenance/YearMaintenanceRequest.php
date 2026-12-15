<?php

namespace App\Http\Requests\Api\V1\Admin\Maintenance;

use Illuminate\Contracts\Validation\ValidationRule;

class YearMaintenanceRequest extends MaintenanceAccessRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return parent::authorize();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'between:2000,2100'],
        ];
    }
}
