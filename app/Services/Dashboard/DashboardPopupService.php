<?php

namespace App\Services\Dashboard;

use App\Models\Member;
use App\Services\Reward\MemberMonthlyRewardService;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;

class DashboardPopupService
{
    public function __construct(private readonly MemberMonthlyRewardService $monthlyRewardService) {}

    /** @return array<string, mixed> */
    public function forMember(int $memberId, int $accountId): array
    {
        $today = CarbonImmutable::now('Asia/Jakarta');
        $date = $today->toDateString();
        $member = Member::query()->with('level')->where('member_status', 1)->findOrFail($memberId);
        $popups = [];
        if ($member->member_birth_date?->format('m-d') === $today->format('m-d')
            && $member->member_birth_date->toDateString() <= $date) {
            $popups[] = [
                'id' => 'birthday:'.$date,
                'type' => 'birthday',
                'title' => 'Selamat ulang tahun, '.$member->member_name.'!',
                'message' => 'Semoga sehat, bahagia, dan sukses selalu. Terima kasih telah bertumbuh bersama keluarga DNY.',
            ];
        }
        if ($member->level?->member_level_is_active
            && in_array($member->level?->member_level_code, ['DST', 'AGT', 'RSL'], true)) {
            $progress = $this->monthlyRewardService->currentProgress($memberId);
            $remaining = (int) $progress['remaining_points'];
            $threshold = match (true) {
                $remaining <= 0 => null,
                $remaining <= 2 => 2,
                $remaining <= 10 => 10,
                $remaining <= 20 => 20,
                default => null,
            };
            if ((int) $progress['minimum_points'] > 0) {
                $popups[] = [
                    'id' => 'monthly-points:'.$date,
                    'type' => 'monthly_points',
                    'title' => $remaining > 0 ? "Kurang {$remaining} poin lagi!" : 'Target poin bulanan tercapai!',
                    'message' => $remaining > 0
                        ? "Poin bulanan Anda {$progress['total_points']} dari minimum {$progress['minimum_points']} poin untuk {$progress['label']}. Yuk, lanjutkan pencapaian Anda sebelum akhir bulan."
                        : "Selamat! Poin bulanan Anda {$progress['total_points']} dari minimum {$progress['minimum_points']} poin untuk {$progress['label']}. Terima kasih atas pencapaian Anda, terus pertahankan semangatnya!",
                    'progress' => [
                        'period' => $today->format('Y-m'),
                        'label' => $progress['label'],
                        'total_points' => (int) $progress['total_points'],
                        'minimum_points' => (int) $progress['minimum_points'],
                        'remaining_points' => $remaining,
                        'threshold' => $threshold,
                    ],
                    'action' => ['label' => 'Lihat Poin Bulanan', 'to' => '/member/rewards/monthly'],
                ];
            }
        }

        return ['date' => $date, 'timezone' => 'Asia/Jakarta', 'viewer_id' => $accountId, 'popups' => $popups];
    }

    /** @return array<string, mixed> */
    public function forAdmin(int $administratorId): array
    {
        $today = CarbonImmutable::now('Asia/Jakarta');
        $members = Member::query()->with('level:member_level_id,member_level_name')
            ->where('member_status', 1)
            ->whereMonth('member_birth_date', $today->month)
            ->whereDay('member_birth_date', $today->day)
            ->where('member_birth_date', '<=', $today->toDateString())
            ->orderBy('member_name')->orderBy('member_id')
            ->get(['member_id', 'member_member_level_id', 'member_name', 'member_code', 'member_mobilephone'])
            ->map(function (Member $member): array {
                $phone = PhoneNumber::normalize($member->member_mobilephone);

                return [
                    'id' => (int) $member->getKey(),
                    'name' => $member->member_name,
                    'code' => $member->member_code,
                    'level' => $member->level?->member_level_name,
                    'mobile_phone' => $member->member_mobilephone,
                    'contact_url' => PhoneNumber::isValid($phone) ? 'https://wa.me/'.substr($phone, 1) : null,
                ];
            })->all();
        $popups = $members === [] ? [] : [[
            'id' => 'member-birthdays:'.$today->toDateString(),
            'type' => 'birthdays',
            'title' => 'Mitra Ulang Tahun Hari Ini',
            'message' => count($members).' mitra berulang tahun hari ini. Mari sampaikan ucapan dan jaga hubungan baik.',
            'members' => $members,
        ]];

        return [
            'date' => $today->toDateString(), 'timezone' => 'Asia/Jakarta',
            'viewer_id' => $administratorId, 'popups' => $popups,
        ];
    }
}
