<?php

namespace App\Http\Controllers\Api\V1\Admin\Maintenance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Maintenance\LogMaintenanceRequest;
use App\Http\Requests\Api\V1\Admin\Maintenance\MaintenanceAccessRequest;
use App\Http\Requests\Api\V1\Admin\Maintenance\RecordMaintenanceDepositRequest;
use App\Http\Requests\Api\V1\Admin\Maintenance\YearMaintenanceRequest;
use App\Services\Maintenance\MaintenanceService;
use Illuminate\Http\JsonResponse;

class MaintenanceController extends Controller
{
    public function __construct(private readonly MaintenanceService $service) {}

    public function summary(MaintenanceAccessRequest $request): JsonResponse
    {
        return $this->respond('Saldo Maintenance berhasil dimuat.', ['results' => $this->service->summary()]);
    }

    public function years(MaintenanceAccessRequest $request): JsonResponse
    {
        return $this->respond('Tahun Maintenance berhasil dimuat.', ['results' => $this->service->years()]);
    }

    public function monthly(YearMaintenanceRequest $request): JsonResponse
    {
        return $this->respond('Rekap Maintenance berhasil dimuat.', ['results' => $this->service->monthly((int) $request->validated('year'))]);
    }

    public function log(LogMaintenanceRequest $request): JsonResponse
    {
        return $this->respond('Riwayat Maintenance berhasil dimuat.', $this->service->logs($request->validated()));
    }

    public function topUp(RecordMaintenanceDepositRequest $request): JsonResponse
    {
        $data = $request->validated();

        return $this->respond('Deposit Maintenance berhasil dicatat.', $this->service->recordDeposit(
            (int) $data['value'], $data['reference'], $data['note'], (int) $request->user('admin_api')->getKey(),
        ));
    }

    /** @param array<string, mixed> $data */
    private function respond(string $message, array $data): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data])
            ->header('Cache-Control', 'private, no-store');
    }
}
