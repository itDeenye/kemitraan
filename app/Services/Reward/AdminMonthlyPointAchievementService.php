<?php

namespace App\Services\Reward;

use App\Libraries\DataTable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AdminMonthlyPointAchievementService
{
    private const MEMBER_TYPES = ['distributor', 'agent', 'reseller'];

    private const MONTHLY_POINTS = 'COALESCE(ledger.member_point_transaction_monthly_points, ledger.member_point_transaction_quantity)';

    /** @param array<string, mixed> $params */
    public function report(array $params): array
    {
        $now = CarbonImmutable::now('Asia/Jakarta');
        $current = $now->year * 100 + $now->month;
        $from = (int) $params['year_from'] * 100 + (int) $params['month_from'];
        $to = (int) $params['year_to'] * 100 + (int) $params['month_to'];

        $rows = $this->closedMonths($from, min($to, $current - 1));
        if ($from <= $current && $current <= $to) {
            $rows->unionAll($this->currentMonth($now));
        }

        return DataTable::select([
            'points.id as id',
            'points.member_id as member_id',
            'member.member_name as member_name',
            'member.member_code as member_code',
            'level.member_level_id as member_level_id',
            'level.member_level_code as member_level_code',
            'level.member_level_name as member_level_name',
            'points.year as year',
            'points.month as month',
            'points.points as points',
            'points.total_spending as total_spending',
            'points.customer_count as customer_count',
            'points.created_at as created_at',
            'points.is_provisional as is_provisional',
        ])
            ->fromSub($rows, 'points')
            ->leftJoin('member', 'member.member_id = points.member_id')
            ->leftJoin('member_level as level', 'level.member_level_id = member.member_member_level_id')
            ->search(['member_name', 'member_code', 'member_level_code', 'member_level_name'])
            ->defaultSort('-year,-month,-points,member_name,id')
            ->allowUnpaginated()
            ->get($params);
    }

    /** @param array<string, mixed> $params */
    public function logs(array $params): array
    {
        $now = CarbonImmutable::now('Asia/Jakarta');
        $from = CarbonImmutable::create((int) $params['year'], (int) $params['month'], 1, 0, 0, 0, 'Asia/Jakarta');
        $ledger = $this->approvedLedger($from, $now)
            ->where('ledger.member_point_transaction_member_id', (int) $params['member_id'])
            ->select([
                'ledger.member_point_transaction_id as id',
                'trx.trx_code as transaction_code',
                'ledger.member_point_transaction_approved_datetime as approved_at',
            ])
            ->selectRaw(self::MONTHLY_POINTS.' as points');

        return DataTable::select([
            'logs.id as id',
            'logs.transaction_code as transaction_code',
            'logs.approved_at as approved_at',
            'logs.points as points',
        ])->fromSub($ledger, 'logs')->defaultSort('-approved_at,-id')->get($params);
    }

    private function closedMonths(int $from, int $to): Builder
    {
        $lastApproved = DB::table('member_point_transaction')
            ->whereColumn('member_point_transaction_member_id', 'member_achievement_member_id')
            ->whereColumn('member_point_transaction_year', 'member_achievement_year')
            ->whereColumn('member_point_transaction_month', 'member_achievement_month')
            ->selectRaw('MAX(member_point_transaction_approved_datetime)');

        return DB::table('member_achievement')
            ->select([
                'member_achievement_id as id',
                'member_achievement_member_id as member_id',
                'member_achievement_year as year',
                'member_achievement_month as month',
                'member_achievement_point as points',
                'member_achievement_total_trx_amount as total_spending',
                'member_achievement_customer_count as customer_count',
            ])
            ->selectSub($lastApproved, 'created_at')
            ->selectRaw('0 as is_provisional')
            ->whereRaw('(member_achievement_year * 100 + member_achievement_month) BETWEEN ? AND ?', [$from, $to]);
    }

    private function currentMonth(CarbonImmutable $now): Builder
    {
        $from = $now->startOfMonth();
        $ledger = $this->approvedLedger($from, $now)
            ->select('ledger.member_point_transaction_member_id as member_id')
            ->selectRaw('SUM('.self::MONTHLY_POINTS.') as points')
            ->selectRaw('SUM(trx.trx_grand_total_price) as total_spending')
            ->selectRaw('MAX(ledger.member_point_transaction_approved_datetime) as approved_at')
            ->groupBy('ledger.member_point_transaction_member_id');

        $customers = DB::table('trx')
            ->whereIn('trx_seller_type', self::MEMBER_TYPES)
            ->where('trx_type', 'retail')
            ->where('trx_buyer_type', 'customer')
            ->whereIn('trx_status', ['processing', 'shipped', 'ready_to_pickup', 'received', 'completed'])
            ->whereBetween('trx_datetime', [$from, $now])
            ->select('trx_seller_id')
            ->selectRaw('COUNT(DISTINCT trx_buyer_id) as customer_count')
            ->groupBy('trx_seller_id');

        return DB::table('member as active')
            ->join('member_level as current_level', 'current_level.member_level_id', '=', 'active.member_member_level_id')
            ->leftJoinSub($ledger, 'purchases', 'purchases.member_id', '=', 'active.member_id')
            ->leftJoinSub($customers, 'customers', 'customers.trx_seller_id', '=', 'active.member_id')
            ->where('active.member_status', 1)
            ->where('active.member_join_datetime', '<=', $now)
            ->whereIn('current_level.member_level_code', ['DST', 'AGT', 'RSL'])
            ->selectRaw('-CAST(active.member_id AS SIGNED) as id, active.member_id as member_id')
            ->selectRaw('? as year, ? as month', [$now->year, $now->month])
            ->selectRaw('COALESCE(purchases.points, 0) as points, COALESCE(purchases.total_spending, 0) as total_spending')
            ->selectRaw('COALESCE(customers.customer_count, 0) as customer_count, purchases.approved_at as created_at')
            ->selectRaw('1 as is_provisional');
    }

    private function approvedLedger(CarbonImmutable $from, CarbonImmutable $now): Builder
    {
        return DB::table('member_point_transaction as ledger')
            ->leftJoin('trx', 'trx.trx_id', '=', 'ledger.member_point_transaction_trx_id')
            ->whereBetween('ledger.member_point_transaction_approved_datetime', [$from, $now->min($from->endOfMonth())]);
    }
}
