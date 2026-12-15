<?php

use App\Services\Maintenance\MaintenanceService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        app(MaintenanceService::class)->accrue();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Keep monthly allocations and the financial audit history intact.
    }
};
