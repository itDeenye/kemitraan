<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const MENU_LINK = '/rewards/monthly-point-achievement-report';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $menus = DB::table('site_administrator_menu');
            $original = (clone $menus)->where('administrator_menu_link', '/rewards/point-achievement-report')
                ->first(['administrator_menu_id', 'administrator_menu_par_id']);
            if ($original === null || (clone $menus)->where('administrator_menu_link', self::MENU_LINK)->exists()) {
                return;
            }

            $menuId = $menus->insertGetId([
                'administrator_menu_par_id' => $original->administrator_menu_par_id,
                'administrator_menu_title' => 'Laporan Poin Bulanan',
                'administrator_menu_description' => 'Progres poin bulanan mitra sebelum closing.',
                'administrator_menu_link' => self::MENU_LINK,
                'administrator_menu_icon' => 'mdi-chart-timeline-variant',
                'administrator_menu_class' => '',
                'administrator_menu_order_by' => 7,
                'administrator_menu_is_active' => 1,
            ], 'administrator_menu_id');
            $privileges = DB::table('site_administrator_privilege');
            $roles = (clone $privileges)->where('administrator_privilege_administrator_menu_id', $original->administrator_menu_id)
                ->distinct()->pluck('administrator_privilege_administrator_group_id');
            foreach ($roles as $role) {
                $privileges->insert([
                    'administrator_privilege_administrator_group_id' => $role,
                    'administrator_privilege_administrator_menu_id' => $menuId,
                ]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::transaction(function (): void {
            $menu = DB::table('site_administrator_menu')->where('administrator_menu_link', self::MENU_LINK);
            DB::table('site_administrator_privilege')
                ->whereIn('administrator_privilege_administrator_menu_id', (clone $menu)->pluck('administrator_menu_id'))->delete();
            $menu->delete();
        });
    }
};
