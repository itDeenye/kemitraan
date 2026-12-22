<?php

namespace App\Http\Requests\Api\V1\Admin\Reward;

use App\Models\SiteAdministrator;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;

class ListMonthlyPointAchievementsRequest extends ListPointAchievementsRequest
{
    public function authorize(): bool
    {
        $administrator = $this->user('admin_api');

        return $administrator instanceof SiteAdministrator
            && $administrator->canAccessMenu('/rewards/monthly-point-achievement-report');
    }

    protected function prepareForValidation(): void
    {
        $today = CarbonImmutable::now('Asia/Jakarta');
        $this->merge([
            'year_from' => $this->input('year_from') ?? $today->year,
            'month_from' => $this->input('month_from') ?? $today->month,
            'year_to' => $this->input('year_to') ?? $today->year,
            'month_to' => $this->input('month_to') ?? $today->month,
        ]);
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $from = $this->integer('year_from') * 100 + $this->integer('month_from');
                $to = $this->integer('year_to') * 100 + $this->integer('month_to');
                if ($from > $to) {
                    $validator->errors()->add('month_to', 'Periode sampai tidak boleh sebelum periode dari.');
                }
            },
        ];
    }
}
