<?php

namespace Tests\Feature\Api\V1;

use App\Models\Member;
use App\Models\MemberAccount;
use App\Models\MemberGroup;
use App\Models\MemberLevel;
use App\Models\MemberPointTransaction;
use App\Models\RewardPointMonthly;
use App\Models\SiteAdministrator;
use App\Models\SiteAdministratorGroup;
use App\Support\BusinessConfig;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardPopupTest extends TestCase
{
    use RefreshDatabase;

    private Member $member;

    private MemberAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 09:00:00', 'Asia/Jakarta'));
        foreach ([[1, 'DST', 'Distributor'], [2, 'AGT', 'Agen Utama'], [3, 'RSL', 'Reseller']] as [$id, $code, $name]) {
            MemberLevel::query()->updateOrCreate(['member_level_id' => $id], [
                'member_level_code' => $code, 'member_level_name' => $name,
                'member_level_point_value' => 5000, 'member_level_is_active' => 1,
            ]);
        }
        $this->member = $this->member('Pemilik Akun', '0001/0000/0000');
        $group = MemberGroup::query()->create([
            'member_group_name' => 'Mitra', 'member_group_description' => '', 'member_group_is_active' => 1,
        ]);
        $this->account = MemberAccount::query()->create([
            'member_account_member_id' => $this->member->getKey(),
            'member_account_member_group_id' => $group->getKey(),
            'member_account_username' => 'popup.test', 'member_account_password' => Hash::make('Password123'),
            'member_account_pin' => '',
        ]);
    }

    private function member(string $name, string $code, ?string $birthDate = null, int $status = 1): Member
    {
        return Member::query()->create([
            'member_member_level_id' => 1, 'member_name' => $name, 'member_code' => $code,
            'member_mobilephone' => '081234567890', 'member_status' => $status,
            'member_birth_date' => $birthDate, 'member_join_datetime' => now(),
        ]);
    }

    private function ledger(Member $member, int $points, ?string $approvedAt = null): void
    {
        MemberPointTransaction::query()->create([
            'member_point_transaction_member_id' => $member->getKey(),
            'member_point_transaction_trx_id' => MemberPointTransaction::query()->count() + 1,
            'member_point_transaction_quantity' => 99,
            'member_point_transaction_monthly_points' => $points,
            'member_point_transaction_annual_points' => 999,
            'member_point_transaction_year' => 2026, 'member_point_transaction_month' => 12,
            'member_point_transaction_approved_datetime' => $approvedAt ?? now(),
        ]);
    }

    public function test_member_and_admin_popup_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/member/dashboard/popups')->assertUnauthorized();
        $this->getJson('/api/v1/admin/dashboard/popups')->assertUnauthorized();
    }

    public function test_birthday_is_private_to_authenticated_member_and_uses_wib_today(): void
    {
        $this->member->update(['member_birth_date' => '1990-12-10']);
        $this->member('Mitra Lain', '0002/0000/0000', '1992-12-10');
        $this->travelTo(Carbon::parse('2026-12-09T18:30:00Z'));
        $response = $this->actingAs($this->account, 'member_api')
            ->getJson('/api/v1/member/dashboard/popups?member_id=999&date=2000-01-01')
            ->assertOk()->assertJsonPath('data.date', '2026-12-10')
            ->assertJsonPath('data.viewer_id', (int) $this->account->getKey())
            ->assertJsonCount(2, 'data.popups')
            ->assertJsonPath('data.popups.0.type', 'birthday')
            ->assertJsonPath('data.popups.0.title', 'Selamat ulang tahun, Pemilik Akun!')
            ->assertJsonMissingPath('data.popups.0.members');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('Mitra Lain', $response->getContent());
        $this->travelTo(Carbon::parse('2026-12-11 00:00:00', 'Asia/Jakarta'));
        $this->getJson('/api/v1/member/dashboard/popups')->assertOk()
            ->assertJsonCount(1, 'data.popups')->assertJsonPath('data.popups.0.type', 'monthly_points');
    }

    public function test_missing_or_future_birth_dates_do_not_generate_greetings(): void
    {
        $this->actingAs($this->account, 'member_api')
            ->getJson('/api/v1/member/dashboard/popups')->assertOk()
            ->assertJsonCount(1, 'data.popups')->assertJsonPath('data.popups.0.type', 'monthly_points');
        $this->member->update(['member_birth_date' => '2090-12-10']);
        $this->getJson('/api/v1/member/dashboard/popups')->assertOk()
            ->assertJsonCount(1, 'data.popups')->assertJsonPath('data.popups.0.type', 'monthly_points');
    }

    public static function pointMilestones(): array
    {
        return [
            'zero points' => [0, null], 'two collected' => [2, null],
            'too far' => [29, null], 'twenty left' => [30, 20], 'eleven left' => [39, 20],
            'ten left' => [40, 10], 'three left' => [47, 10], 'two left' => [48, 2],
            'one left' => [49, 2], 'qualified' => [50, null], 'above target' => [60, null],
        ];
    }

    #[DataProvider('pointMilestones')]
    public function test_daily_monthly_reminders_include_every_point_total(int $points, ?int $threshold): void
    {
        $this->ledger($this->member, $points);
        $this->ledger($this->member, 200, '2026-11-30 23:59:59');
        $other = $this->member('Mitra Lain', '0002/0000/0000');
        $this->ledger($other, 400);
        $response = $this->actingAs($this->account, 'member_api')
            ->getJson('/api/v1/member/dashboard/popups?year=2025&month=1')->assertOk();
        $response->assertJsonCount(1, 'data.popups')
            ->assertJsonPath('data.popups.0.id', 'monthly-points:2026-12-10')
            ->assertJsonPath('data.popups.0.type', 'monthly_points')
            ->assertJsonPath('data.popups.0.progress.total_points', $points)
            ->assertJsonPath('data.popups.0.progress.minimum_points', 50)
            ->assertJsonPath('data.popups.0.progress.remaining_points', max(0, 50 - $points))
            ->assertJsonPath('data.popups.0.progress.threshold', $threshold)
            ->assertJsonPath('data.popups.0.progress.period', '2026-12')
            ->assertJsonPath('data.popups.0.title', $points < 50 ? 'Kurang '.(50 - $points).' poin lagi!' : 'Target poin bulanan tercapai!');
        $this->assertSame(3, MemberPointTransaction::query()->count());
        $this->assertSame(0, RewardPointMonthly::query()->count());
    }

    public function test_targets_follow_each_level_and_business_configuration(): void
    {
        $this->ledger($this->member, 30);
        $this->member->update(['member_member_level_id' => 2]);
        $this->actingAs($this->account, 'member_api')->getJson('/api/v1/member/dashboard/popups')
            ->assertOk()->assertJsonCount(1, 'data.popups')
            ->assertJsonPath('data.popups.0.progress.minimum_points', 30)
            ->assertJsonPath('data.popups.0.progress.remaining_points', 0)
            ->assertJsonPath('data.popups.0.title', 'Target poin bulanan tercapai!');
        BusinessConfig::put('reward_monthly', ['reward_monthly_min_qty_agent' => 40]);
        $this->getJson('/api/v1/member/dashboard/popups')->assertOk()
            ->assertJsonPath('data.popups.0.progress.minimum_points', 40)
            ->assertJsonPath('data.popups.0.progress.remaining_points', 10);
        $this->member->update(['member_member_level_id' => 3]);
        MemberPointTransaction::query()->delete();
        $this->ledger($this->member, 18);
        $this->getJson('/api/v1/member/dashboard/popups')->assertOk()
            ->assertJsonPath('data.popups.0.progress.minimum_points', 20)
            ->assertJsonPath('data.popups.0.progress.remaining_points', 2);
    }

    public function test_birthday_and_monthly_reminder_can_be_queued_together_without_creating_reward_records(): void
    {
        $this->member->update(['member_birth_date' => '1990-12-10']);
        $this->ledger($this->member, 48);
        $this->actingAs($this->account, 'member_api')->getJson('/api/v1/member/dashboard/popups')->assertOk()
            ->assertJsonCount(2, 'data.popups')->assertJsonPath('data.popups.0.type', 'birthday')
            ->assertJsonPath('data.popups.1.type', 'monthly_points');
        $this->assertDatabaseCount('reward_point_monthly', 0);
        $this->assertDatabaseCount('notification', 0);
    }

    public function test_current_progress_matches_the_existing_reward_page_and_resets_next_month(): void
    {
        $this->ledger($this->member, 40);
        $this->actingAs($this->account, 'member_api');
        $progress = $this->getJson('/api/v1/member/rewards/monthly/growth?year=2026&month=12')
            ->assertOk()->json('data.summary');
        $popup = $this->getJson('/api/v1/member/dashboard/popups')->assertOk()
            ->json('data.popups.0.progress');
        foreach (['total_points', 'minimum_points', 'remaining_points'] as $field) {
            $this->assertSame($progress[$field], $popup[$field]);
        }
        $this->travelTo(Carbon::parse('2027-01-01 00:00:00', 'Asia/Jakarta'));
        $this->getJson('/api/v1/member/dashboard/popups')->assertOk()->assertJsonCount(1, 'data.popups')
            ->assertJsonPath('data.popups.0.id', 'monthly-points:2027-01-01')
            ->assertJsonPath('data.popups.0.progress.total_points', 0)
            ->assertJsonPath('data.popups.0.progress.remaining_points', 50);
    }

    public function test_leap_day_birthday_is_matched_by_month_and_day(): void
    {
        $this->member->update(['member_birth_date' => '2000-02-29']);
        $this->travelTo(Carbon::parse('2028-02-29 09:00:00', 'Asia/Jakarta'));
        $this->actingAs($this->account, 'member_api')->getJson('/api/v1/member/dashboard/popups')
            ->assertOk()->assertJsonPath('data.popups.0.type', 'birthday');
        $this->travel(1)->days();
        $this->getJson('/api/v1/member/dashboard/popups')->assertOk()
            ->assertJsonCount(1, 'data.popups')->assertJsonPath('data.popups.0.type', 'monthly_points');
    }

    public function test_admin_receives_only_active_members_with_birthdays_today_and_safe_contacts(): void
    {
        $birthday = $this->member('Ayu', '0002/0000/0000', '1990-12-10');
        $invalidPhone = $this->member('Budi', '0003/0000/0000', '1991-12-10');
        $invalidPhone->update(['member_mobilephone' => 'javascript:alert(1)']);
        $this->member('Nonaktif', '0004/0000/0000', '1992-12-10', 2);
        $this->member('Terhapus', '0005/0000/0000', '1992-12-10', 3);
        $this->member('Besok', '0006/0000/0000', '1992-12-11');
        $group = SiteAdministratorGroup::query()->create([
            'administrator_group_title' => 'Admin', 'administrator_group_is_active' => 1,
        ]);
        $admin = SiteAdministrator::query()->create([
            'administrator_administrator_group_id' => $group->getKey(), 'administrator_username' => 'popup.admin',
            'administrator_password' => Hash::make('Password123'), 'administrator_name' => 'Admin',
            'administrator_email' => 'admin@example.test', 'administrator_image' => '', 'administrator_is_active' => 1,
        ]);
        $this->actingAs($admin, 'admin_api')->getJson('/api/v1/admin/dashboard/popups')->assertOk()
            ->assertJsonCount(1, 'data.popups')->assertJsonCount(2, 'data.popups.0.members')
            ->assertJsonPath('data.popups.0.members.0.id', (int) $birthday->getKey())
            ->assertJsonPath('data.popups.0.members.0.contact_url', 'https://wa.me/6281234567890')
            ->assertJsonPath('data.popups.0.members.1.contact_url', null)
            ->assertJsonMissingPath('data.popups.0.members.0.birth_date');
    }

    public function test_inactive_member_cannot_access_popup_endpoint(): void
    {
        $this->member->update(['member_status' => 2]);
        $this->actingAs($this->account, 'member_api')->getJson('/api/v1/member/dashboard/popups')->assertForbidden();
    }
}
