<?php

namespace Tests\Feature;

use App\Exceptions\ProcessException;
use App\Services\Maintenance\MaintenanceService;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MaintenanceBillingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Exercise each billing scenario from the state before the deployment bootstrap.
        foreach ([MaintenanceService::MONTH, MaintenanceService::LOG, MaintenanceService::ACCOUNT] as $table) {
            DB::table($table)->delete();
        }
    }

    public function test_billing_starts_in_november_and_catches_up_each_month_once(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 10:00:00', 'Asia/Jakarta'));
        $service = app(MaintenanceService::class);
        $this->assertSame(1, $service->accrue()['created_months']);
        $this->assertSame(-4000000, $service->summary()['balance']);
        $this->assertSame(4000000, $service->monthly(2026)[10]['bill']);
        $this->assertSame(4000000, $service->monthly(2026)[11]['bill']);
        $this->assertSame(4000000, $service->monthly(2026)[11]['min_royalty']);
        $this->assertSame(-4000000, $service->monthly(2026)[11]['insufficient']);
        $this->assertSame(-8000000, $service->monthly(2026)[11]['saldo']);
        $this->assertSame(4000000, (int) DB::table(MaintenanceService::ACCOUNT)->value('royalty_fee_acc'));
        $this->assertSame(0, $service->monthly(2027)[0]['bill']);
        $this->assertSame(0, $service->monthly(2026)[11]['royalty']);
        $this->assertSame('Belum Lunas', $service->monthly(2026)[11]['status']);
        $this->assertSame(0, $service->accrue()['created_months']);
        $this->assertDatabaseCount('report_royalty_fee_log_monthly', 2);
        $this->assertDatabaseCount('report_royalty_fee_log', 1);
        $this->assertSame(['2026-11-01', '2026-12-01'], DB::table('report_royalty_fee_log_monthly')->orderBy('royalty_fee_log_monthly_year_month')->pluck('royalty_fee_log_monthly_year_month')->all());
        $this->travelTo(Carbon::parse('2027-01-01 00:00:00', 'Asia/Jakarta'));
        $this->artisan('maintenance:accrue')->assertSuccessful();
        $this->artisan('maintenance:accrue')->assertSuccessful();
        $this->assertSame(-8000000, $service->summary()['balance']);
        $this->assertSame(4000000, $service->monthly(2026)[11]['royalty']);
        $this->assertSame(4000000, $service->monthly(2026)[11]['bill']);
        $this->assertSame(4000000, $service->monthly(2027)[0]['bill']);
        $this->assertSame(0, $service->monthly(2027)[0]['royalty']);
        $this->assertSame(-12000000, $service->monthly(2027)[0]['saldo']);
        $this->assertDatabaseCount('report_royalty_fee_log', 2);
    }

    public function test_no_billing_before_start_and_the_first_runs_at_wib_month_boundary(): void
    {
        $this->travelTo(Carbon::parse('2026-10-31T16:59:59Z'));
        $service = app(MaintenanceService::class);
        $this->assertSame(0, $service->accrue()['created_months']);
        $this->assertDatabaseCount('report_royalty_fee_log', 0);
        $this->travelTo(Carbon::parse('2026-10-31T17:00:00Z'));
        $this->assertSame(0, $service->accrue()['created_months']);
        $this->travelTo(Carbon::parse('2026-11-30T16:59:59Z'));
        $this->assertSame(0, $service->accrue()['created_months']);
        $this->travelTo(Carbon::parse('2026-11-30T17:00:00Z'));
        $this->assertSame(1, $service->accrue()['created_months']);
        $this->assertSame(-4000000, $service->summary()['balance']);
    }

    public function test_payment_allocation_is_oldest_first_and_keeps_surplus_for_next_month(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 10:00:00', 'Asia/Jakarta'));
        $service = app(MaintenanceService::class);
        $service->recordDeposit(10000000, 'bank-001', 'Confirmed deposit', 1);
        $months = $service->monthly(2026);
        $this->assertSame(4000000, $months[10]['paid']);
        $this->assertSame(4000000, $months[11]['paid']);
        $this->assertSame(0, $months[11]['unpaid']);
        $this->assertSame(10000000, $months[11]['top_up']);
        $this->assertSame(2000000, $months[11]['saldo']);
        $this->assertSame(6000000, $service->summary()['balance']);
        $this->travelTo(Carbon::parse('2027-01-01 00:01:00', 'Asia/Jakarta'));
        $service->accrue();
        $this->assertSame(4000000, $service->monthly(2026)[11]['paid']);
        $this->assertSame(2000000, $service->summary()['balance']);
        $this->assertSame(4000000, $service->monthly(2027)[0]['bill']);
        $this->assertSame(0, $service->monthly(2027)[0]['royalty']);
        $this->travelTo(Carbon::parse('2027-02-01 00:01:00', 'Asia/Jakarta'));
        $service->accrue();
        $january = $service->monthly(2027)[0];
        $this->assertSame(2000000, $january['paid']);
        $this->assertSame(2000000, $january['unpaid']);
        $this->assertSame(-2000000, $january['saldo']);
    }

    public function test_future_or_malformed_manual_period_is_rejected_without_creating_invoices(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 10:00:00', 'Asia/Jakarta'));
        foreach (['2027-01', '2026-12', '2026-13', 'garbage', '2026-10'] as $period) {
            $this->artisan('maintenance:accrue', ['period' => $period])->assertFailed();
        }
        $this->assertDatabaseCount('report_royalty_fee_log', 0);
    }

    public function test_duplicate_reference_with_changed_note_is_rejected_without_altering_balance(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 10:00:00', 'Asia/Jakarta'));
        $service = app(MaintenanceService::class);
        $service->recordDeposit(1000000, 'bank-001', 'Confirmed', 1);
        $this->expectException(ProcessException::class);
        try {
            $service->recordDeposit(1000000, 'bank-001', 'Changed', 1);
        } finally {
            $this->assertSame(-3000000, $service->summary()['balance']);
            $this->assertDatabaseCount('report_royalty_fee_log', 2);
        }
    }

    public function test_schedule_runs_on_the_first_in_jakarta_and_is_protected_against_overlap(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains((string) $event->command, 'maintenance:accrue'));
        $this->assertNotNull($event);
        $this->assertSame('1 0 1 * *', $event->expression);
        $this->assertSame('Asia/Jakarta', $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertTrue($event->onOneServer);
    }

    public function test_deposit_uses_the_same_booking_instant_for_month_and_history_at_midnight(): void
    {
        $this->travelTo(Carbon::parse('2026-12-31 23:59:59', 'Asia/Jakarta'));
        $service = app(MaintenanceService::class);
        $service->accrue();
        $crossedMidnight = false;
        DB::listen(function (QueryExecuted $query) use (&$crossedMidnight): void {
            if (! $crossedMidnight && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'report_royalty_fee_log_monthly')) {
                $crossedMidnight = true;
                $this->travelTo(Carbon::parse('2027-01-01 00:00:01', 'Asia/Jakarta'));
            }
        });
        $service->recordDeposit(1000000, 'midnight', 'Confirmed', 1);
        $this->assertTrue($crossedMidnight);
        $this->assertSame(1000000, $service->monthly(2026)[11]['top_up']);
        $this->assertDatabaseHas('report_royalty_fee_log', [
            'royalty_fee_log_type' => 'in', 'royalty_fee_log_input_datetime' => '2026-12-31 23:59:59',
        ]);
    }

    public function test_deposit_in_running_month_is_preserved_and_expense_is_posted_only_after_the_month_closes(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 10:00:00', 'Asia/Jakarta'));
        $service = app(MaintenanceService::class);
        $service->recordDeposit(1000000, 'advance-001', 'Confirmed advance', 1);
        $november = $service->monthly(2026)[10];
        $this->assertSame(1000000, $november['top_up']);
        $this->assertSame(0, $november['royalty']);
        $this->assertSame(4000000, $november['bill']);
        $this->assertSame(-3000000, $november['saldo']);
        $this->assertSame('Belum Lunas', $november['status']);
        $this->assertSame(1000000, $service->summary()['balance']);
        $this->assertDatabaseCount('report_royalty_fee_log', 1);
        $this->travelTo(Carbon::parse('2026-12-01 00:01:00', 'Asia/Jakarta'));
        $this->assertSame(1, $service->accrue()['created_months']);
        $this->assertSame(0, $service->accrue()['created_months']);
        $november = $service->monthly(2026)[10];
        $this->assertSame(1000000, $november['top_up']);
        $this->assertSame(4000000, $november['bill']);
        $this->assertSame(1000000, $november['paid']);
        $this->assertSame(3000000, $november['unpaid']);
        $this->assertSame(-3000000, $service->summary()['balance']);
        $this->assertDatabaseCount('report_royalty_fee_log', 2);
    }

    public function test_client_migration_posts_only_closed_expenses_once_and_keeps_audit_history_on_rollback(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 10:00:00', 'Asia/Jakarta'));
        $migration = require database_path('migrations/2026_12_11_160423_initialize_closed_maintenance_periods.php');
        $migration->up();
        $migration->up();
        $migration->down();
        $service = app(MaintenanceService::class);
        $this->assertSame(-4000000, $service->summary()['balance']);
        $this->assertSame(4000000, $service->monthly(2026)[10]['bill']);
        $this->assertSame(4000000, $service->monthly(2026)[11]['bill']);
        $this->assertSame(0, $service->monthly(2026)[11]['royalty']);
        $this->assertSame(-8000000, $service->monthly(2026)[11]['saldo']);
        $this->assertDatabaseCount('report_royalty_fee_log_monthly', 2);
        $this->assertDatabaseCount('report_royalty_fee_log', 1);
    }

    public function test_client_migration_preserves_existing_deposits_while_initializing_closed_periods(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 10:00:00', 'Asia/Jakarta'));
        $service = app(MaintenanceService::class);
        $service->recordDeposit(1000000, 'migration-001', 'Confirmed advance', 1);
        $this->travelTo(Carbon::parse('2026-12-11 10:00:00', 'Asia/Jakarta'));
        $migration = require database_path('migrations/2026_12_11_160423_initialize_closed_maintenance_periods.php');
        $migration->up();
        $migration->up();
        $this->assertSame(-3000000, $service->summary()['balance']);
        $this->assertSame(1000000, $service->monthly(2026)[10]['paid']);
        $this->assertSame(1000000, $service->monthly(2026)[10]['top_up']);
        $this->assertSame(3000000, $service->monthly(2026)[10]['unpaid']);
        $this->assertDatabaseCount('report_royalty_fee_log', 2);
    }

    public function test_client_migration_does_not_post_actual_expense_for_the_running_month(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 10:00:00', 'Asia/Jakarta'));
        $migration = require database_path('migrations/2026_12_11_160423_initialize_closed_maintenance_periods.php');
        $migration->up();
        $this->assertSame(0, app(MaintenanceService::class)->summary()['balance']);
        $this->assertDatabaseCount('report_royalty_fee_log', 0);
        $this->assertDatabaseCount('report_royalty_fee_log_monthly', 1);
        $this->assertSame(4000000, app(MaintenanceService::class)->monthly(2026)[10]['bill']);
        $this->assertSame(0, app(MaintenanceService::class)->monthly(2026)[10]['royalty']);
    }

    public function test_running_minimum_migration_opens_missing_month_without_posting_actual_expense(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 10:00:00', 'Asia/Jakarta'));
        $service = app(MaintenanceService::class);
        $service->accrue();
        // Reproduce the previous deployment, which stored only November's closed period.
        DB::table(MaintenanceService::MONTH)->where('royalty_fee_log_monthly_year_month', '2026-12-01')->delete();
        $migration = require database_path('migrations/2026_12_11_161730_open_running_maintenance_minimum.php');
        $migration->up();
        $migration->up();
        $this->assertSame(-4000000, $service->summary()['balance']);
        $this->assertSame(0, $service->monthly(2026)[11]['royalty']);
        $this->assertSame(4000000, $service->monthly(2026)[11]['bill']);
        $this->assertSame(-8000000, $service->monthly(2026)[11]['saldo']);
        $this->assertDatabaseCount(MaintenanceService::MONTH, 2);
        $this->assertDatabaseCount(MaintenanceService::LOG, 1);
    }

    public function test_running_minimum_migration_keeps_existing_deposit_and_actual_journal_unchanged(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 10:00:00', 'Asia/Jakarta'));
        $service = app(MaintenanceService::class);
        $service->recordDeposit(1000000, 'existing-deposit', 'Confirmed deposit', 1);
        DB::table(MaintenanceService::MONTH)->where('royalty_fee_log_monthly_year_month', '2026-12-01')->update([
            'royalty_fee_log_monthly_min' => 0, 'royalty_fee_log_monthly_bill' => 0,
            'royalty_fee_log_monthly_unpaid' => 0, 'royalty_fee_log_monthly_paid' => 0,
        ]);
        $migration = require database_path('migrations/2026_12_11_161730_open_running_maintenance_minimum.php');
        $migration->up();
        $migration->up();
        $december = $service->monthly(2026)[11];
        $this->assertSame(-3000000, $service->summary()['balance']);
        $this->assertSame(1000000, $december['top_up']);
        $this->assertSame(0, $december['royalty']);
        $this->assertSame(4000000, $december['bill']);
        $this->assertSame(-7000000, $december['saldo']);
        $this->assertDatabaseCount(MaintenanceService::LOG, 2);
    }
}
