<?php

namespace App\Console\Commands;

use App\Exceptions\ProcessException;
use App\Services\Maintenance\MaintenanceService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('maintenance:accrue {period? : Bulan terakhir yang dibukukan (YYYY-MM), default bulan lalu}')]
#[Description('Bukukan Maintenance mulai November 2026 hanya untuk bulan yang sudah selesai, tanpa menggandakan tagihan')]
class AccrueMaintenance extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(MaintenanceService $service): int
    {
        try {
            $result = $service->accrue($this->argument('period'));
        } catch (ProcessException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info($result['created_months'].' periode Maintenance baru dibukukan.');

        return self::SUCCESS;
    }
}
