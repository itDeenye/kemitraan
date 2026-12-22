<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Models\Member;
use App\Models\MemberAchievement;
use App\Models\Product;
use App\Models\RewardPointMonthly;
use App\Models\RewardStockist;
use App\Models\SiteAdministrator;
use App\Models\SiteAdministratorGroup;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminRewardReportApiTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const MONTHLY_POINTS = '/api/v1/admin/rewards/monthly-point-achievements';

    public function test_monthly_point_report_menu_migration_preserves_original_menu_and_role_scope(): void
    {
        $this->seed(AccessControlSeeder::class);
        $migration = require database_path('migrations/2026_12_22_094341_add_monthly_point_achievement_admin_menu.php');
        $menus = DB::table('site_administrator_menu');
        $access = DB::table('site_administrator_privilege');
        $original = (clone $menus)->where('administrator_menu_link', '/rewards/point-achievement-report')->first();
        $restricted = SiteAdministratorGroup::query()->create([
            'administrator_group_title' => 'Tanpa Akses Laporan Poin',
            'administrator_group_type' => 'administrator',
            'administrator_group_is_active' => 1,
        ]);
        $migration->down();
        $migration->up();
        $migration->up();

        $menu = (clone $menus)->where('administrator_menu_link', '/rewards/monthly-point-achievement-report');
        $this->assertSame(1, (clone $menu)->count());
        $created = (clone $menu)->first();
        $this->assertSame((int) $original->administrator_menu_par_id, (int) $created->administrator_menu_par_id);
        $this->assertDatabaseHas('site_administrator_privilege', [
            'administrator_privilege_administrator_menu_id' => $created->administrator_menu_id,
            'administrator_privilege_administrator_group_id' => 2,
        ]);
        $this->assertDatabaseMissing('site_administrator_privilege', [
            'administrator_privilege_administrator_menu_id' => $created->administrator_menu_id,
            'administrator_privilege_administrator_group_id' => $restricted->getKey(),
        ]);
        $migration->down();
        $this->assertFalse($menu->exists());
        $this->assertDatabaseHas('site_administrator_menu', ['administrator_menu_id' => $original->administrator_menu_id]);
        $this->assertFalse($access->where('administrator_privilege_administrator_menu_id', $created->administrator_menu_id)->exists());
    }

    public function test_monthly_point_report_shows_current_ledger_progress_before_closing(): void
    {
        $this->travelTo(now('Asia/Jakarta')->setDate(2026, 8, 15)->setTime(12, 0));
        $this->actingAs($this->createAdministrator(), 'admin_api');
        $this->createData();
        foreach ([
            [2, 'Agen Tanpa Poin', 2, 1, '2026-08-01 00:00:00'],
            [3, 'Mitra Nonaktif', 3, 0, '2026-08-01 00:00:00'],
            [4, 'Mitra Bulan Depan', 3, 1, '2026-09-01 00:00:00'],
        ] as [$id, $name, $level, $status, $joined]) {
            Member::query()->create([
                'member_id' => $id, 'member_code' => "TEST-{$id}", 'member_name' => $name,
                'member_member_level_id' => $level, 'member_status' => $status, 'member_join_datetime' => $joined,
            ]);
        }

        foreach ([
            [2, 'processing', true, 200000, '2026-08-01 00:00:00', 3],
            [3, 'shipped', false, 100000, '2026-08-05 10:00:00', null],
            [4, 'waiting_payment', true, 500000, null, null],
            [5, 'completed', false, 100000, '2026-07-31 23:59:59', 70],
            [6, 'completed', false, 100000, '2026-08-16 00:00:00', 60],
            [7, 'completed', false, 50000, '2026-08-15 12:00:00', 0],
        ] as [$id, $status, $po, $amount, $approved, $points]) {
            DB::table('trx')->insert(array_replace($this->trxPayload(), [
                'trx_id' => $id, 'trx_code' => "MONTHLY-{$id}", 'trx_status' => $status, 'trx_is_preorder' => $po,
                'trx_grand_total_price' => $amount, 'trx_grand_total_nett_price' => $amount + 10000,
            ]));
            if ($approved !== null) {
                DB::table('member_point_transaction')->insert([
                    'member_point_transaction_member_id' => 1,
                    'member_point_transaction_trx_id' => $id,
                    'member_point_transaction_quantity' => 2,
                    'member_point_transaction_monthly_points' => $points,
                    'member_point_transaction_annual_points' => 90,
                    'member_point_transaction_year' => 2026,
                    'member_point_transaction_month' => (int) substr($approved, 5, 2),
                    'member_point_transaction_approved_datetime' => $approved,
                ]);
            }
        }
        foreach ([[8, 20, 'completed'], [9, 20, 'processing'], [10, 21, 'completed'], [11, 22, 'cancelled']] as [$id, $buyer, $status]) {
            DB::table('trx')->insert(array_replace($this->trxPayload(), [
                'trx_id' => $id, 'trx_code' => "RETAIL-{$id}", 'trx_type' => 'retail',
                'trx_seller_type' => 'distributor', 'trx_seller_id' => 1, 'trx_buyer_type' => 'customer', 'trx_buyer_id' => $buyer,
                'trx_status' => $status, 'trx_datetime' => '2026-08-02 00:00:00',
            ]));
        }

        $this->getJson(self::MONTHLY_POINTS.'?sort=-points&limit=1')
            ->assertOk()->assertJsonPath('data.pagination.total_data', 2)->assertJsonCount(1, 'data.results')
            ->assertJsonPath('data.results.0.member.id', 1)
            ->assertJsonPath('data.results.0.period', ['year' => 2026, 'month' => 8])
            ->assertJsonPath('data.results.0.points', 5)
            ->assertJsonPath('data.results.0.total_spending', 350000)
            ->assertJsonPath('data.results.0.customer_count', 2)
            ->assertJsonPath('data.results.0.created_at', '2026-08-15 12:00:00')
            ->assertJsonPath('data.results.0.is_provisional', true);
        $this->getJson(self::MONTHLY_POINTS.'?filter[member_level_id]=2&search=Agen&pagination=false')
            ->assertOk()->assertJsonCount(1, 'data.results')->assertJsonMissingPath('data.pagination')
            ->assertJsonPath('data.results.0.member.id', 2)->assertJsonPath('data.results.0.points', 0)
            ->assertJsonPath('data.results.0.created_at', null);

        $this->getJson(self::MONTHLY_POINTS.'/logs?member_id=1&year=2026&month=8&limit=2')
            ->assertOk()->assertJsonPath('data.pagination.total_data', 3)->assertJsonCount(2, 'data.results')
            ->assertJsonPath('data.results.0.transaction_code', 'MONTHLY-7')
            ->assertJsonPath('data.results.0.points', 0)
            ->assertJsonPath('data.results.0.approved_at', '2026-08-15 12:00:00')
            ->assertJsonPath('data.results.1.transaction_code', 'MONTHLY-3')
            ->assertJsonPath('data.results.1.points', 2);
        $this->getJson(self::MONTHLY_POINTS.'/logs?member_id=1&year=2026&month=8&limit=2&page=2')
            ->assertOk()->assertJsonCount(1, 'data.results')
            ->assertJsonPath('data.results.0.transaction_code', 'MONTHLY-2')
            ->assertJsonPath('data.results.0.points', 3);
        $this->getJson(self::MONTHLY_POINTS.'/logs?member_id=2&year=2026&month=8')
            ->assertOk()->assertJsonCount(0, 'data.results');
        $this->getJson(self::MONTHLY_POINTS.'/logs?member_id=1&year=2026&month=7')
            ->assertOk()->assertJsonCount(1, 'data.results')
            ->assertJsonPath('data.results.0.transaction_code', 'MONTHLY-5');
        $this->getJson(self::MONTHLY_POINTS.'?year_from=2026&month_from=7&year_to=2026&month_to=7')
            ->assertOk()->assertJsonPath('data.results.0.points', 25)
            ->assertJsonPath('data.results.0.created_at', '2026-07-31 23:59:59');

        $this->assertDatabaseCount('member_achievement', 1);
        $this->assertDatabaseCount('reward_point_monthly', 2);
    }

    public function test_monthly_point_report_combines_closed_period_and_current_progress_only_once(): void
    {
        $this->travelTo(now('Asia/Jakarta')->setDate(2026, 8, 15)->setTime(12, 0));
        $this->actingAs($this->createAdministrator(), 'admin_api');
        $this->createData();
        MemberAchievement::query()->create([
            'member_achievement_member_id' => 1,
            'member_achievement_year' => 2026,
            'member_achievement_month' => 8,
            'member_achievement_point' => 999,
            'member_achievement_create_datetime' => '2026-08-10 00:00:00',
        ]);

        $this->getJson(self::MONTHLY_POINTS.'?year_from=2026&month_from=7&year_to=2026&month_to=9')
            ->assertOk()->assertJsonCount(2, 'data.results')
            ->assertJsonPath('data.results.0.period.month', 8)->assertJsonPath('data.results.0.points', 0)
            ->assertJsonPath('data.results.0.is_provisional', true)
            ->assertJsonPath('data.results.1.period.month', 7)->assertJsonPath('data.results.1.points', 25)
            ->assertJsonPath('data.results.1.is_provisional', false);
        $this->getJson(self::MONTHLY_POINTS.'?year_from=2026&month_from=7&year_to=2026&month_to=7')
            ->assertOk()->assertJsonCount(1, 'data.results')->assertJsonPath('data.results.0.points', 25);
        $this->getJson('/api/v1/admin/rewards/point-achievements?year_from=2026&month_from=8&year_to=2026&month_to=8')
            ->assertOk()->assertJsonPath('data.results.0.points', 999)->assertJsonMissingPath('data.results.0.is_provisional');
    }

    public function test_monthly_point_report_requires_admin_access_and_an_ordered_period(): void
    {
        $this->getJson(self::MONTHLY_POINTS)->assertUnauthorized();
        $admin = $this->createAdministrator();
        $this->actingAs($admin, 'admin_api');
        $this->getJson(self::MONTHLY_POINTS.'?month_from=13')->assertUnprocessable()->assertJsonValidationErrors('month_from');
        $this->getJson(self::MONTHLY_POINTS.'?year_from=2026&month_from=9&year_to=2026&month_to=8')
            ->assertUnprocessable()->assertJsonValidationErrors('month_to');
        $admin->group->update(['administrator_group_type' => 'administrator']);
        $this->actingAs($admin->fresh(), 'admin_api');
        $this->getJson(self::MONTHLY_POINTS)->assertForbidden();
    }

    public function test_monthly_point_logs_require_report_access_and_an_exact_period(): void
    {
        $url = self::MONTHLY_POINTS.'/logs';
        $this->getJson($url)->assertUnauthorized();
        $admin = $this->createAdministrator();
        $this->actingAs($admin, 'admin_api');
        $this->getJson($url.'?year=2026&month=13')
            ->assertUnprocessable()->assertJsonValidationErrors(['member_id', 'month']);
        $admin->group->update(['administrator_group_type' => 'administrator']);
        $this->actingAs($admin->fresh(), 'admin_api');
        $this->getJson($url.'?member_id=1&year=2026&month=8')->assertForbidden();
    }

    public function test_reward_and_report_menus_use_existing_business_data(): void
    {
        $this->actingAs($this->createAdministrator(), 'admin_api');
        $this->createData();

        $this->getJson('/api/v1/admin/rewards/monthly?filter[year]=2026&filter[month]=7')
            ->assertOk()
            ->assertJsonCount(1, 'data.results')
            ->assertJsonPath('data.results.0.member.level.code', 'DST')
            ->assertJsonPath('data.results.0.total_points', 25)
            ->assertJsonPath('data.results.0.bank.code', 'BCA')
            ->assertJsonPath('data.results.0.bank.name', 'Bank Central Asia')
            ->assertJsonPath('data.results.0.bank.account_name', 'Distributor Utama')
            ->assertJsonPath('data.results.0.bank.account_number', '1234567890');
        $this->getJson('/api/v1/admin/rewards/monthly/1')
            ->assertOk()
            ->assertJsonPath('data.bank.code', 'BCA')
            ->assertJsonPath('data.bank.name', 'Bank Central Asia')
            ->assertJsonPath('data.bank.account_name', 'Distributor Utama')
            ->assertJsonPath('data.bank.account_number', '1234567890');
        $this->getJson('/api/v1/admin/rewards/monthly/2')->assertNotFound();
        $this->postJson('/api/v1/admin/rewards/monthly/1/process')
            ->assertOk()
            ->assertJsonPath('data.is_processed', true);
        DB::table('member_bank_account')->where('member_bank_account_id', 1)->update([
            'member_bank_account_is_active' => 0,
        ]);
        $this->getJson('/api/v1/admin/rewards/monthly/1')
            ->assertOk()
            ->assertJsonPath('data.bank.id', 0)
            ->assertJsonPath('data.bank.code', '-')
            ->assertJsonPath('data.bank.name', '-')
            ->assertJsonPath('data.bank.account_name', '-')
            ->assertJsonPath('data.bank.account_number', '-');
        $this->getJson('/api/v1/admin/rewards/monthly?filter[year]=2026&filter[month]=7')
            ->assertOk()
            ->assertJsonPath('data.results.0.bank.id', 0)
            ->assertJsonPath('data.results.0.bank.name', '-')
            ->assertJsonPath('data.results.0.bank.account_number', '-');

        $this->getJson('/api/v1/admin/rewards/stockists?filter[year]=2026')
            ->assertOk()
            ->assertJsonPath('data.results.0.voucher_value', 1250000)
            ->assertJsonPath('data.results.0.remaining_value', 0)
            ->assertJsonPath('data.results.0.status', 'used');

        $this->getJson('/api/v1/admin/rewards/point-achievements?year_from=2026&month_from=7&year_to=2026&month_to=7')
            ->assertOk()
            ->assertJsonPath('data.results.0.points', 25)
            ->assertJsonPath('data.results.0.total_spending', 50000000);

        $this->getJson('/api/v1/admin/reports/sales?date_from=2026-07-01&date_to=2026-07-31&pagination_bool=false')
            ->assertOk()
            ->assertJsonPath('data.results.0.code', 'TRX-REPORT-001')
            ->assertJsonMissingPath('data.pagination');
        $this->getJson('/api/v1/admin/reports/partnerships?date_from=2026-07-01&date_to=2026-07-31')
            ->assertOk()
            ->assertJsonPath('data.results.0.purchase_amount', 50000000);
        $this->getJson('/api/v1/admin/reports/stocks?date_from=2026-07-01&date_to=2026-07-31')
            ->assertOk()
            ->assertJsonPath('data.results.0.starting_balance', 10)
            ->assertJsonPath('data.results.0.ending_balance', 12);
        $this->getJson('/api/v1/admin/reports/cash-income?date_from=2026-07-01&date_to=2026-07-31')
            ->assertOk()
            ->assertJsonPath('data.results.0.payment.status', 'approved')
            ->assertJsonPath('data.results.0.payment.amount', 50000000);
    }

    public function test_stockist_status_filters_match_list_and_detail_including_expired_vouchers(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 15)->setTime(14, 0));
        $this->actingAs($this->createAdministrator(), 'admin_api');
        $this->createData();
        foreach ([
            2 => [0, 0, '2026-10-16'],
            3 => [0, 0, '2026-10-14'],
            4 => [1000, 0, '2026-10-14'],
            5 => [500, 0, '2026-10-15'],
        ] as $id => [$used, $trxId, $expiry]) {
            RewardStockist::query()->create([
                'reward_stockist_id' => $id, 'reward_stockist_member_id' => 1,
                'reward_stockist_year' => 2026, 'reward_stockist_month' => $id,
                'reward_stockist_bonus_value' => 1000, 'reward_stockist_used_value' => $used,
                'reward_stockist_used_trx_id' => $trxId, 'reward_stockist_expiry_date' => $expiry,
                'reward_stockist_created_datetime' => now(),
            ]);
        }
        foreach (['available' => [5, 2], 'used' => [4, 1], 'expired' => [3]] as $status => $ids) {
            $response = $this->getJson('/api/v1/admin/rewards/stockists?'.http_build_query([
                'filter' => ['status' => $status], 'sort' => '-id',
            ]))->assertOk()->assertJsonCount(count($ids), 'data.results')
                ->assertJsonPath('data.pagination.total_data', count($ids));
            $this->assertSame($ids, array_column($response->json('data.results'), 'id'));
            foreach ($ids as $index => $id) {
                $response->assertJsonPath("data.results.{$index}.status", $status);
                $this->getJson('/api/v1/admin/rewards/stockists/'.$id)->assertOk()->assertJsonPath('data.status', $status);
            }
        }
        $this->getJson('/api/v1/admin/rewards/stockists?filter[status]=unknown')->assertUnprocessable();
    }

    private function createData(): void
    {
        DB::table('warehouse')->insert(['warehouse_id' => 1, 'warehouse_name' => 'Pusat', 'warehouse_legal_name' => 'PT DNY']);
        DB::table('product_category')->insert(['product_category_id' => 1, 'product_category_name' => 'Skincare']);
        Product::query()->create([
            'product_id' => 1,
            'product_product_category_id' => 1,
            'product_code' => 'SRM-001',
            'product_name' => 'Serum DNY',
            'product_customer_price' => 150000,
            'product_is_active' => 1,
            'product_is_deleted' => 0,
        ]);
        Member::query()->create([
            'member_id' => 1,
            'member_code' => 'DST-001',
            'member_member_level_id' => 1,
            'member_parent_member_id' => 0,
            'member_name' => 'Distributor Utama',
            'member_join_datetime' => '2026-07-01 08:00:00',
            'member_status' => 1,
        ]);
        DB::table('ref_bank')->insert([
            'bank_id' => 1,
            'bank_code' => 'BCA',
            'bank_name' => 'Bank Central Asia',
        ]);
        DB::table('member_bank_account')->insert([
            'member_bank_account_id' => 1,
            'member_bank_account_member_id' => 1,
            'member_bank_account_bank_id' => 1,
            'member_bank_account_name' => 'Distributor Utama',
            'member_bank_account_number' => '1234567890',
            'member_bank_account_is_active' => 1,
            'member_bank_account_is_default' => 1,
        ]);
        DB::table('warehouse_stock')->insert([
            'warehouse_stock_id' => 1,
            'warehouse_stock_warehouse_id' => 1,
            'warehouse_stock_product_id' => 1,
            'warehouse_stock_balance' => 12,
        ]);
        DB::table('warehouse_stock_log')->insert([
            [
                'warehouse_stock_log_id' => 1,
                'warehouse_stock_log_warehouse_id' => 1,
                'warehouse_stock_log_product_id' => 1,
                'warehouse_stock_log_type' => 'in',
                'warehouse_stock_log_quantity' => 5,
                'warehouse_stock_log_balance' => 15,
                'warehouse_stock_log_note' => 'Stok masuk',
                'warehouse_stock_log_datetime' => '2026-07-05 08:00:00',
            ],
            [
                'warehouse_stock_log_id' => 2,
                'warehouse_stock_log_warehouse_id' => 1,
                'warehouse_stock_log_product_id' => 1,
                'warehouse_stock_log_type' => 'out',
                'warehouse_stock_log_quantity' => 3,
                'warehouse_stock_log_balance' => 12,
                'warehouse_stock_log_note' => 'Stok keluar',
                'warehouse_stock_log_datetime' => '2026-07-06 08:00:00',
            ],
        ]);
        DB::table('trx')->insert($this->trxPayload());
        DB::table('trx_payment_transfer')->insert([
            'payment_transfer_id' => 1,
            'payment_transfer_trx_id' => 1,
            'payment_transfer_bill_amount' => 50000000,
            'payment_transfer_bank_id' => 1,
            'payment_transfer_account_name' => 'PT DNY',
            'payment_transfer_account_number' => '123456',
            'payment_transfer_amount' => 50000000,
            'payment_transfer_datetime' => '2026-07-11 08:00:00',
            'payment_transfer_approval_status' => 'approved',
            'payment_transfer_approval_admin_id' => 1,
            'payment_transfer_approval_datetime' => '2026-07-11 09:00:00',
            'payment_transfer_note' => 'Sesuai',
        ]);
        RewardPointMonthly::query()->create([
            'reward_point_monthly_id' => 1,
            'reward_point_monthly_member_id' => 1,
            'reward_point_monthly_member_level_id' => 1,
            'reward_point_monthly_year' => 2026,
            'reward_point_monthly_month' => 7,
            'reward_point_monthly_total_qty' => 25,
            'reward_point_monthly_bonus_value' => 5000,
            'reward_point_monthly_is_processed' => 0,
        ]);
        RewardPointMonthly::query()->create([
            'reward_point_monthly_id' => 2,
            'reward_point_monthly_upline_id' => 1,
            'reward_point_monthly_upline_level_id' => 1,
            'reward_point_monthly_member_id' => 2,
            'reward_point_monthly_member_level_id' => 2,
            'reward_point_monthly_year' => 2026,
            'reward_point_monthly_month' => 7,
            'reward_point_monthly_total_qty' => 20,
            'reward_point_monthly_bonus_value' => 80000,
            'reward_point_monthly_is_processed' => 0,
        ]);
        RewardStockist::query()->create([
            'reward_stockist_id' => 1,
            'reward_stockist_member_id' => 1,
            'reward_stockist_year' => 2026,
            'reward_stockist_month' => 7,
            'reward_stockist_total_trx_amount' => 50000000,
            'reward_stockist_bonus_value' => 1250000,
            'reward_stockist_used_value' => 250000,
            'reward_stockist_used_trx_id' => 1,
            'reward_stockist_expiry_date' => '2026-08-31',
            'reward_stockist_created_datetime' => '2026-07-31 23:59:59',
        ]);
        MemberAchievement::query()->create([
            'member_achievement_id' => 1,
            'member_achievement_member_id' => 1,
            'member_achievement_year' => 2026,
            'member_achievement_month' => 7,
            'member_achievement_point' => 25,
            'member_achievement_customer_count' => 5,
            'member_achievement_total_trx_amount' => 50000000,
            'member_achievement_create_datetime' => '2026-07-31 23:59:59',
        ]);
    }

    /** @return array<string, mixed> */
    private function trxPayload(): array
    {
        return [
            'trx_id' => 1,
            'trx_code' => 'TRX-REPORT-001',
            'trx_seller_type' => 'warehouse',
            'trx_seller_id' => 1,
            'trx_buyer_type' => 'distributor',
            'trx_buyer_id' => 1,
            'trx_type' => 'stock',
            'trx_total_price' => 50000000,
            'trx_grand_total_price' => 50000000,
            'trx_grand_total_nett_price' => 50000000,
            'trx_bill_amount' => 50000000,
            'trx_payment_method' => 'transfer',
            'trx_shipping_method' => 'courier_manual',
            'trx_status' => 'completed',
            'trx_status_datetime' => '2026-07-10 08:00:00',
            'trx_datetime' => '2026-07-10 08:00:00',
        ];
    }

    private function createAdministrator(): SiteAdministrator
    {
        $group = SiteAdministratorGroup::query()->create([
            'administrator_group_title' => 'Super Administrator',
            'administrator_group_type' => 'superuser',
            'administrator_group_is_active' => 1,
        ]);

        return SiteAdministrator::query()->create([
            'administrator_id' => 1,
            'administrator_administrator_group_id' => $group->getKey(),
            'administrator_username' => 'reward.admin',
            'administrator_password' => Hash::make('Secret123'),
            'administrator_name' => 'Reward Admin',
            'administrator_email' => 'reward.admin@example.test',
            'administrator_image' => '',
            'administrator_is_active' => 1,
        ]);
    }
}
