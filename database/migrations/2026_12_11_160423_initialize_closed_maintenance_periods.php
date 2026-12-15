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
        // Financial bookings and audit history are retained; corrections require a forward change.
    }
};
