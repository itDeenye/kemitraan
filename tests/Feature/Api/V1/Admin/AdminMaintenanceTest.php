<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Models\SiteAdministrator;
use App\Models\SiteAdministratorGroup;
use App\Services\Maintenance\MaintenanceService;
use Carbon\Carbon;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Keep API read/write tests independent of the deployment bootstrap.
        foreach ([MaintenanceService::MONTH, MaintenanceService::LOG, MaintenanceService::ACCOUNT] as $table) {
            DB::table($table)->delete();
        }
    }

    private function admin(bool $allowed = true): SiteAdministrator
    {
        $this->travelTo(Carbon::parse('2026-12-11 10:00:00', 'Asia/Jakarta'));
        $this->seed(AccessControlSeeder::class);
        $group = $allowed ? SiteAdministratorGroup::findOrFail(1) : SiteAdministratorGroup::query()->create([
            'administrator_group_title' => 'No maintenance access', 'administrator_group_type' => 'administrator',
            'administrator_group_is_active' => 1,
        ]);
        $admin = SiteAdministrator::query()->create([
            'administrator_administrator_group_id' => $group->getKey(), 'administrator_username' => 'maintenance.test',
            'administrator_password' => Hash::make('Password123'), 'administrator_name' => 'Finance',
            'administrator_email' => 'maintenance@example.test', 'administrator_image' => '', 'administrator_is_active' => 1,
        ]);
        $this->actingAs($admin, 'admin_api');

        return $admin;
    }

    public function test_endpoints_require_admin_and_maintenance_menu_access(): void
    {
        $this->getJson('/api/v1/admin/maintenance/summary')->assertUnauthorized();
        $this->postJson('/api/v1/admin/maintenance/topup', [])->assertUnauthorized();
        $this->admin(false);
        foreach (['summary', 'years', 'monthly?year=2026', 'log?year=2026&month=11'] as $path) {
            $this->getJson('/api/v1/admin/maintenance/'.$path)->assertForbidden();
        }
        $this->postJson('/api/v1/admin/maintenance/topup', ['value' => 4000000, 'reference' => 'no-access', 'note' => 'Must not save'])->assertForbidden();
        $this->assertDatabaseCount('report_royalty_fee_log', 0);
    }

    public function test_monthly_report_returns_twelve_months_and_reads_do_not_create_invoices(): void
    {
        $this->admin();
        $this->getJson('/api/v1/admin/maintenance/monthly?year=2026')->assertOk()->assertJsonCount(12, 'data.results');
        $this->getJson('/api/v1/admin/maintenance/summary')->assertOk()->assertJsonPath('data.results.balance', 0);
        $this->getJson('/api/v1/admin/maintenance/years')->assertOk()->assertJsonPath('data.results', [2026]);
        $this->assertDatabaseCount('report_royalty_fee_log_monthly', 0);
        app(MaintenanceService::class)->accrue();
        $this->getJson('/api/v1/admin/maintenance/monthly?year=2026')->assertOk()
            ->assertJsonCount(12, 'data.results')
            ->assertJsonPath('data.results.0.month_formatted', 'Januari')->assertJsonPath('data.results.0.bill', 0)
            ->assertJsonPath('data.results.9.status', '-')
            ->assertJsonPath('data.results.10.period', '2026-11')->assertJsonPath('data.results.10.min_royalty', 4000000)
            ->assertJsonPath('data.results.10.bill', 4000000)->assertJsonPath('data.results.10.unpaid', 4000000)
            ->assertJsonPath('data.results.10.status', 'Belum Lunas')
            ->assertJsonPath('data.results.11.royalty', 4000000)
            ->assertJsonPath('data.results.11.min_royalty', 4000000)
            ->assertJsonPath('data.results.11.bill', 4000000)
            ->assertJsonPath('data.results.11.insufficient', 0)
            ->assertJsonPath('data.results.11.unpaid', 4000000)
            ->assertJsonPath('data.results.11.status', 'Belum Lunas')
            ->assertJsonPath('data.results.11.saldo', -8000000);
        $response = $this->getJson('/api/v1/admin/maintenance/summary')->assertOk()->assertJsonPath('data.results.balance', -8000000);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->getJson('/api/v1/admin/maintenance/monthly?year=abc')->assertUnprocessable();
        $this->getJson('/api/v1/admin/maintenance/monthly')->assertUnprocessable();
    }

    public function test_deposit_retries_are_idempotent_and_month_detail_has_search_and_pagination(): void
    {
        $admin = $this->admin();
        $payload = ['value' => 5000000, 'note' => 'Transfer terkonfirmasi', 'reference' => 'bank-001'];
        $this->postJson('/api/v1/admin/maintenance/topup', $payload)->assertOk()
            ->assertJsonPath('data.replayed', false)->assertJsonPath('data.summary.balance', -3000000);
        $this->postJson('/api/v1/admin/maintenance/topup', $payload)->assertOk()
            ->assertJsonPath('data.replayed', true)->assertJsonPath('data.summary.balance', -3000000);
        $this->assertDatabaseCount('report_royalty_fee_log', 3);
        $this->getJson('/api/v1/admin/maintenance/summary')->assertOk()->assertJsonPath('data.results.balance', -3000000);
        $this->getJson('/api/v1/admin/maintenance/monthly?year=2026')->assertOk()
            ->assertJsonPath('data.results.11.royalty', 4000000)
            ->assertJsonPath('data.results.11.paid', 1000000)
            ->assertJsonPath('data.results.11.unpaid', 3000000)
            ->assertJsonPath('data.results.11.saldo', -3000000);
        $this->getJson('/api/v1/admin/maintenance/log?year=2026&month=12&search=Transfer&limit=1')
            ->assertOk()->assertJsonCount(1, 'data.results')->assertJsonPath('data.pagination.total_data', 1)
            ->assertJsonPath('data.results.0.reference', 'bank-001')
            ->assertJsonPath('data.results.0.administrator_id', (int) $admin->getKey());
        $this->getJson('/api/v1/admin/maintenance/log?year=2026&month=11&limit=1')
            ->assertOk()->assertJsonCount(1, 'data.results')->assertJsonPath('data.results.0.type', 'out');
        $this->postJson('/api/v1/admin/maintenance/topup', [...$payload, 'value' => 6000000])->assertStatus(409);
        $this->assertSame(5000000, (int) DB::table('report_royalty_fee')->value('royalty_fee_paid'));
    }

    public function test_card_balance_matches_the_current_month_with_existing_topup_without_modifying_the_list(): void
    {
        $admin = $this->admin();
        $service = app(MaintenanceService::class);
        $service->recordDeposit(4000000, 'existing-live-topup', 'Previously recorded deposit', (int) $admin->getKey());
        $months = $this->getJson('/api/v1/admin/maintenance/monthly?year=2026')->assertOk()->json('data.results');
        $account = DB::table(MaintenanceService::ACCOUNT)->first();
        $logs = DB::table(MaintenanceService::LOG)->orderBy('royalty_fee_log_id')->get()->all();

        $this->getJson('/api/v1/admin/maintenance/summary')->assertOk()->assertJsonPath('data.results', [
            'balance' => -4000000, 'accrued' => 8000000, 'paid' => 4000000,
        ]);
        $this->getJson('/api/v1/admin/maintenance/monthly?year=2027')->assertOk();
        $this->getJson('/api/v1/admin/maintenance/summary')->assertOk()->assertJsonPath('data.results.balance', -4000000);
        $this->getJson('/api/v1/admin/maintenance/monthly?year=2026')->assertOk()->assertJsonPath('data.results', $months);
        $this->assertSame(-4000000, $months[11]['saldo']);
        $this->assertEquals($account, DB::table(MaintenanceService::ACCOUNT)->first());
        $this->assertEquals($logs, DB::table(MaintenanceService::LOG)->orderBy('royalty_fee_log_id')->get()->all());
    }

    public function test_invalid_deposits_and_periods_do_not_write_anything(): void
    {
        $this->admin();
        foreach ([0, -1, '1.5', 4294967296, 'abc'] as $value) {
            $this->postJson('/api/v1/admin/maintenance/topup', ['value' => $value, 'note' => 'Test', 'reference' => 'bad-value'])->assertUnprocessable();
        }
        foreach ([['note' => ' '], ['reference' => ''], ['reference' => "bad' OR 1=1"]] as $invalid) {
            $this->postJson('/api/v1/admin/maintenance/topup', array_replace(['value' => 1, 'note' => 'Test', 'reference' => 'valid-ref'], $invalid))->assertUnprocessable();
        }
        $this->getJson('/api/v1/admin/maintenance/log?year=2026&month=13')->assertUnprocessable();
        $this->assertDatabaseCount('report_royalty_fee_log', 0);
    }

    public function test_menu_is_installed_and_retained_when_access_control_is_reseeded(): void
    {
        $this->admin();
        $menu = DB::table('site_administrator_menu')->where('administrator_menu_link', '/report/maintenance')->first();
        $this->assertNotNull($menu);
        $this->assertSame('Maintenance', $menu->administrator_menu_title);
        $this->seed(AccessControlSeeder::class);
        $this->assertSame(1, DB::table('site_administrator_menu')->where('administrator_menu_link', '/report/maintenance')->count());
    }

    public function test_menu_migration_preserves_existing_report_parent_and_restricts_inherited_roles(): void
    {
        $this->admin();
        $migration = require database_path('migrations/2026_12_11_135332_add_maintenance_admin_menu.php');
        $migration->down();
        $parent = DB::table('site_administrator_menu')->where('administrator_menu_title', 'Laporan')->value('administrator_menu_id');
        $migration->up();
        $migration->up();
        $menu = DB::table('site_administrator_menu')->where('administrator_menu_link', '/report/maintenance')->first();
        $this->assertSame((int) $parent, (int) $menu->administrator_menu_par_id);
        $this->assertSame(1, DB::table('site_administrator_menu')->where('administrator_menu_link', '/report/maintenance')->count());
        $this->assertDatabaseHas('site_administrator_privilege', [
            'administrator_privilege_administrator_menu_id' => $menu->administrator_menu_id,
            'administrator_privilege_administrator_group_id' => 2,
        ]);
        $migration->down();
        $this->assertDatabaseHas('site_administrator_menu', ['administrator_menu_id' => $parent]);
    }
}
