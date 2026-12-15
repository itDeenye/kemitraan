<?php

namespace App\Services\Maintenance;

use App\Exceptions\ProcessException;
use App\Libraries\DataTable;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class MaintenanceService
{
    public const ACCOUNT = 'report_royalty_fee';

    public const LOG = 'report_royalty_fee_log';

    public const MONTH = 'report_royalty_fee_log_monthly';

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('maintenance.timezone'));
    }

    /** @return array{balance: int, accrued: int, paid: int} */
    public function summary(): array
    {
        $account = DB::table(self::ACCOUNT)->where('royalty_fee_id', 1)->first();
        $accrued = (int) ($account?->royalty_fee_acc ?? 0);
        $paid = (int) ($account?->royalty_fee_paid ?? 0);

        return ['balance' => $paid - $accrued, 'accrued' => $accrued, 'paid' => $paid];
    }

    /** @return list<int> */
    public function years(): array
    {
        $firstYear = (int) substr(config('maintenance.start_period'), 0, 4);

        return range(max($firstYear, $this->now()->year), $firstYear);
    }

    /** @return list<array<string, mixed>> */
    public function monthly(int $year): array
    {
        $rows = DB::table(self::MONTH)
            ->where('royalty_fee_log_monthly_year_month', '>=', sprintf('%04d-01-01', $year))
            ->where('royalty_fee_log_monthly_year_month', '<', sprintf('%04d-01-01', $year + 1))
            ->get()->keyBy('royalty_fee_log_monthly_year_month');
        $result = [];
        for ($month = 1; $month <= 12; $month++) {
            $period = sprintf('%04d-%02d-01', $year, $month);
            $row = $rows->get($period);
            $value = fn (string $field): int => (int) ($row?->{'royalty_fee_log_monthly_'.$field} ?? 0);
            $royalty = $value('value_out');
            $minimum = $value('min');
            $result[] = [
                'period' => substr($period, 0, 7),
                'month_formatted' => CarbonImmutable::create($year, $month, 1)->locale('id')->translatedFormat('F'),
                'top_up' => $value('value_in'), 'royalty' => $royalty, 'min_royalty' => $minimum,
                'insufficient' => min(0, $royalty - $minimum), 'bill' => $value('bill'),
                'paid' => $value('paid'), 'unpaid' => $value('unpaid'),
                'saldo' => $value('balance'), 'balance' => $value('balance'),
                'status' => $row === null || $value('bill') === 0 ? '-' : ($row->royalty_fee_log_monthly_status === 'paid' ? 'Lunas' : 'Belum Lunas'),
                'turnover' => 0, 'turnover_threshold' => 0, 'excess_percentage' => 0, 'currency' => 'IDR',
            ];
        }

        return $result;
    }

    /** @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function logs(array $params): array
    {
        $start = CarbonImmutable::create((int) $params['year'], (int) $params['month'], 1, 0, 0, 0, config('maintenance.timezone'));
        $result = DataTable::select([
            'royalty_fee_log_id as id', 'royalty_fee_log_value as value', 'royalty_fee_log_type as type',
            'royalty_fee_log_note as note', 'royalty_fee_log_input_datetime as input_at',
            'royalty_fee_log_input_administrator_id as administrator_id',
        ])->from(self::LOG)->where('royalty_fee_log_input_datetime', '>=', $start)
            ->where('royalty_fee_log_input_datetime', '<', $start->addMonth())
            ->search(['note'])->defaultSort('-id')->get($params);
        $result['results'] = $result['results']->map(function (object $row): array {
            preg_match('/^Deposit \(([^)]+)\): /', (string) $row->note, $matches);

            return [
                'id' => (int) $row->id, 'value' => (int) $row->value, 'type' => $row->type,
                'note' => $row->note, 'input_at' => $row->input_at,
                'administrator_id' => $row->administrator_id === null ? null : (int) $row->administrator_id,
                'reference' => $matches[1] ?? null, 'currency' => 'IDR',
            ];
        });

        return $result;
    }

    /** @return array<string, mixed> */
    public function accrue(?string $period = null): array
    {
        $now = $this->now();
        $lastClosed = $now->startOfMonth()->subMonth()->format('Y-m');
        $start = config('maintenance.start_period');
        if ($period !== null && (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $period) || $period < $start || $period > $lastClosed)) {
            throw new ProcessException('Periode harus YYYY-MM, mulai November 2026 dan hanya untuk bulan yang sudah selesai.');
        }

        return DB::transaction(function () use ($period, $lastClosed, $now): array {
            $account = $this->lockAccount();
            $created = $this->ensureMonths($account, $period ?? $lastClosed);
            $this->ensureRunningMonth($now->format('Y-m'));
            $this->allocate($account);

            return ['created_months' => $created, 'summary' => $this->summary()];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function recordDeposit(int $value, string $reference, string $note, int $administratorId): array
    {
        $note = trim($note);
        if ($value <= 0 || $value > 4294967295 || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/D', $reference) || $note === '' || $administratorId <= 0) {
            throw new ProcessException('Data deposit Maintenance tidak valid.');
        }
        if ($this->now()->format('Y-m') < config('maintenance.start_period')) {
            throw new ProcessException('Periode Maintenance belum dimulai.');
        }

        return DB::transaction(function () use ($value, $reference, $note, $administratorId): array {
            $account = $this->lockAccount();
            $bookedAt = $this->now();
            $prefix = 'Deposit ('.$reference.'): ';
            $existing = DB::table(self::LOG)->where('royalty_fee_log_type', 'in')
                ->whereRaw('SUBSTR(royalty_fee_log_note, 1, ?) = ?', [strlen($prefix), $prefix])->first();
            if ($existing !== null) {
                if ((int) $existing->royalty_fee_log_value !== $value
                    || $existing->royalty_fee_log_note !== $prefix.$note
                    || (int) $existing->royalty_fee_log_input_administrator_id !== $administratorId) {
                    throw new ProcessException('Referensi deposit sudah digunakan dengan data berbeda.', 409);
                }

                return ['id' => (int) $existing->royalty_fee_log_id, 'replayed' => true, 'summary' => $this->summary()];
            }
            $period = $bookedAt->format('Y-m');
            $this->ensureMonths($account, $bookedAt->startOfMonth()->subMonth()->format('Y-m'));
            $this->ensureRunningMonth($period);
            $month = DB::table(self::MONTH)->where('royalty_fee_log_monthly_year_month', $period.'-01')->first();
            $monthlyDeposit = (int) $month->royalty_fee_log_monthly_value_in + $value;
            if ($monthlyDeposit > 4294967295) {
                throw new ProcessException('Total deposit bulan ini melampaui kapasitas pencatatan.');
            }
            DB::table(self::MONTH)->where('royalty_fee_log_monthly_id', $month->royalty_fee_log_monthly_id)
                ->update(['royalty_fee_log_monthly_value_in' => $monthlyDeposit]);
            $id = DB::table(self::LOG)->insertGetId([
                'royalty_fee_log_value' => $value, 'royalty_fee_log_type' => 'in', 'royalty_fee_log_note' => $prefix.$note,
                'royalty_fee_log_input_datetime' => $bookedAt->toDateTimeString(),
                'royalty_fee_log_input_administrator_id' => $administratorId,
            ], 'royalty_fee_log_id');
            $account->royalty_fee_paid = (int) $account->royalty_fee_paid + $value;
            $this->allocate($account);

            return ['id' => (int) $id, 'replayed' => false, 'summary' => $this->summary()];
        }, 3);
    }

    private function lockAccount(): object
    {
        DB::table(self::ACCOUNT)->insertOrIgnore([
            'royalty_fee_id' => 1, 'royalty_fee_acc' => 0, 'royalty_fee_paid' => 0,
            'royalty_fee_last_updated_datetime' => $this->now()->toDateTimeString(),
        ]);

        return DB::table(self::ACCOUNT)->where('royalty_fee_id', 1)->lockForUpdate()->first();
    }

    private function monthlyMinimum(): int
    {
        $minimum = (int) config('maintenance.monthly_minimum');
        if ($minimum <= 0 || $minimum > 4294967295) {
            throw new ProcessException('Konfigurasi minimum Maintenance tidak valid.');
        }

        return $minimum;
    }

    private function ensureRunningMonth(string $period): void
    {
        if ($period < config('maintenance.start_period')) {
            return;
        }
        $date = $period.'-01';
        $month = DB::table(self::MONTH)->where('royalty_fee_log_monthly_year_month', $date)->first();
        if ($month !== null && (int) $month->royalty_fee_log_monthly_bill > 0) {
            return;
        }
        $minimum = $this->monthlyMinimum();
        DB::table(self::MONTH)->updateOrInsert(['royalty_fee_log_monthly_year_month' => $date], [
            'royalty_fee_log_monthly_min' => $minimum,
            'royalty_fee_log_monthly_bill' => $minimum,
            'royalty_fee_log_monthly_unpaid' => $minimum,
        ]);
    }

    private function ensureMonths(object $account, string $through): int
    {
        $minimum = $this->monthlyMinimum();
        $date = CarbonImmutable::createFromFormat('!Y-m', config('maintenance.start_period'), config('maintenance.timezone'));
        $created = 0;
        for (; $date->format('Y-m') <= $through; $date = $date->addMonth()) {
            $period = $date->toDateString();
            $month = DB::table(self::MONTH)->where('royalty_fee_log_monthly_year_month', $period)->first();
            if ($month !== null && (int) $month->royalty_fee_log_monthly_value_out > 0) {
                continue;
            }
            DB::table(self::MONTH)->updateOrInsert(['royalty_fee_log_monthly_year_month' => $period], [
                'royalty_fee_log_monthly_value_out' => $minimum,
                'royalty_fee_log_monthly_min' => $minimum, 'royalty_fee_log_monthly_bill' => $minimum,
                'royalty_fee_log_monthly_unpaid' => $minimum,
            ]);
            DB::table(self::LOG)->insert([
                'royalty_fee_log_value' => $minimum, 'royalty_fee_log_type' => 'out',
                'royalty_fee_log_note' => 'Maintenance bulan '.$date->locale('id')->translatedFormat('F Y'),
                'royalty_fee_log_input_datetime' => $date->startOfDay()->toDateTimeString(),
                'royalty_fee_log_input_administrator_id' => null,
            ]);
            $account->royalty_fee_acc = (int) $account->royalty_fee_acc + $minimum;
            $created++;
        }

        return $created;
    }

    private function allocate(object $account): void
    {
        $available = (int) $account->royalty_fee_paid;
        $balance = 0;
        foreach (DB::table(self::MONTH)->orderBy('royalty_fee_log_monthly_year_month')->get() as $month) {
            $bill = (int) $month->royalty_fee_log_monthly_bill;
            $paid = min($available, $bill);
            $available -= $paid;
            $balance += (int) $month->royalty_fee_log_monthly_value_in - $bill;
            DB::table(self::MONTH)->where('royalty_fee_log_monthly_id', $month->royalty_fee_log_monthly_id)->update([
                'royalty_fee_log_monthly_paid' => $paid, 'royalty_fee_log_monthly_unpaid' => $bill - $paid,
                'royalty_fee_log_monthly_status' => $paid === $bill ? 'paid' : 'unpaid',
                'royalty_fee_log_monthly_balance' => $balance,
            ]);
        }
        DB::table(self::ACCOUNT)->where('royalty_fee_id', 1)->update([
            'royalty_fee_acc' => (int) $account->royalty_fee_acc, 'royalty_fee_paid' => (int) $account->royalty_fee_paid,
            'royalty_fee_last_updated_datetime' => $this->now()->toDateTimeString(),
        ]);
    }
}
