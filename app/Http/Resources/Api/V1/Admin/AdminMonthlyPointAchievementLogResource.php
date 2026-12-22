<?php

namespace App\Http\Resources\Api\V1\Admin;

use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;

class AdminMonthlyPointAchievementLogResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'transaction_code' => $this->transaction_code,
            'points' => (int) $this->points,
            'approved_at' => $this->approved_at,
        ];
    }
}
