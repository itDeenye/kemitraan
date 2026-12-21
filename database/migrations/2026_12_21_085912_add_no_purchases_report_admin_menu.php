<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const MENU_LINK = '/report/member-rankings/no-purchases';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $menus = DB::table('site_administrator_menu');
            $source = (clone $menus)->where('administrator_menu_link', '/report/member-rankings/purchases')
                ->first(['administrator_menu_id', 'administrator_menu_par_id']);
            if ($source === null || (clone $menus)->where('administrator_menu_link', self::MENU_LINK)->exists()) {
                return;
            }

            $menuId = $menus->insertGetId([
                'administrator_menu_par_id' => $source->administrator_menu_par_id,
                'administrator_menu_title' => 'Mitra Belum Belanja',
                'administrator_menu_description' => '',
                'administrator_menu_link' => self::MENU_LINK,
                'administrator_menu_icon' => 'mdi-cart-off',
                'administrator_menu_class' => '',
                'administrator_menu_order_by' => 6,
                'administrator_menu_is_active' => 1,
            ], 'administrator_menu_id');

            $privileges = DB::table('site_administrator_privilege');
            $roles = (clone $privileges)->where('administrator_privilege_administrator_menu_id', $source->administrator_menu_id)
                ->distinct()->pluck('administrator_privilege_administrator_group_id');
            foreach ($roles as $roleId) {
                $privileges->insert([
                    'administrator_privilege_administrator_group_id' => $roleId,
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
            $ids = (clone $menu)->pluck('administrator_menu_id');
            DB::table('site_administrator_privilege')->whereIn('administrator_privilege_administrator_menu_id', $ids)->delete();
            $menu->delete();
        });
    }
};
