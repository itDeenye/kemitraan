<?php

namespace App\Http\Requests\Api\V1\Admin\Maintenance;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class LogMaintenanceRequest extends YearMaintenanceRequest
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
            ...parent::rules(),
            'month' => ['required', 'integer', 'between:1,12'],
            'search' => ['nullable', 'string', 'max:100'],
            'field_search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'limit' => ['nullable', 'integer', 'between:1,100'],
            'sort' => ['nullable', Rule::in(['id', '-id', 'input_at', '-input_at', 'value', '-value', 'type', '-type'])],
        ];
    }
}
