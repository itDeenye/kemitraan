<?php

namespace App\Http\Requests\Api\V1\Admin\Reward;

use App\Models\SiteAdministrator;
use Illuminate\Foundation\Http\FormRequest;

class ListMonthlyPointAchievementLogsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $administrator = $this->user('admin_api');

        return $administrator instanceof SiteAdministrator
            && $administrator->canAccessMenu('/rewards/monthly-point-achievement-report');
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'member_id' => ['required', 'integer', 'min:1', 'exists:member,member_id'],
            'year' => ['required', 'integer', 'between:2020,2100'],
            'month' => ['required', 'integer', 'between:1,12'],
            'page' => ['nullable', 'integer', 'min:1'],
            'limit' => ['nullable', 'integer', 'between:1,100'],
        ];
    }
}
