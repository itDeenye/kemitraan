<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $menus = DB::table('site_administrator_menu');
        if (! (clone $menus)->exists() || (clone $menus)->where('administrator_menu_link', '/report/maintenance')->exists()) {
            return;
        }
        $nextId = max(200, (int) (clone $menus)->max('administrator_menu_id') + 1);
        $parent = (clone $menus)->where('administrator_menu_par_id', 0)->where('administrator_menu_title', 'Laporan')->value('administrator_menu_id');
        if ($parent === null) {
            $parent = $nextId++;
            $menus->insert([
                'administrator_menu_id' => $parent, 'administrator_menu_par_id' => 0, 'administrator_menu_title' => 'Laporan',
                'administrator_menu_description' => 'Laporan peringkat mitra.', 'administrator_menu_link' => '#',
                'administrator_menu_icon' => 'mdi-file-chart-outline', 'administrator_menu_class' => '',
                'administrator_menu_order_by' => 12, 'administrator_menu_is_active' => 1,
            ]);
        }
        $menus->insert([
            'administrator_menu_id' => $nextId, 'administrator_menu_par_id' => $parent,
            'administrator_menu_title' => 'Maintenance', 'administrator_menu_description' => 'Rekap biaya Maintenance bulanan.',
            'administrator_menu_link' => '/report/maintenance', 'administrator_menu_icon' => 'mdi-tools',
            'administrator_menu_class' => '', 'administrator_menu_order_by' => 5, 'administrator_menu_is_active' => 1,
        ]);
        $source = (clone $menus)->where('administrator_menu_link', '/transactions/payment-verification')->value('administrator_menu_id');
        if ($source !== null) {
            $privileges = DB::table('site_administrator_privilege');
            foreach ((clone $privileges)->where('administrator_privilege_administrator_menu_id', $source)
                ->distinct()->pluck('administrator_privilege_administrator_group_id') as $group) {
                $privileges->insert([
                    'administrator_privilege_administrator_group_id' => $group,
                    'administrator_privilege_administrator_menu_id' => $nextId,
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $ids = DB::table('site_administrator_menu')->where('administrator_menu_link', '/report/maintenance')->pluck('administrator_menu_id');
        DB::table('site_administrator_privilege')->whereIn('administrator_privilege_administrator_menu_id', $ids)->delete();
        DB::table('site_administrator_menu')->whereIn('administrator_menu_id', $ids)->delete();
    }
};
