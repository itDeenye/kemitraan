<?php

namespace App\Http\Requests\Api\V1\Admin\Maintenance;

use Illuminate\Contracts\Validation\ValidationRule;

class RecordMaintenanceDepositRequest extends MaintenanceAccessRequest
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
            'value' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'reference' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/D'],
            'note' => ['required', 'string', 'max:1000'],
        ];
    }
}
