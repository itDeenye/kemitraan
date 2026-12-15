<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('report_royalty_fee', function (Blueprint $table) {
            $table->increments('royalty_fee_id');
            $table->unsignedBigInteger('royalty_fee_acc')->default(0);
            $table->unsignedBigInteger('royalty_fee_paid')->default(0);
            $table->dateTime('royalty_fee_last_updated_datetime');
        });
        Schema::create('report_royalty_fee_log', function (Blueprint $table) {
            $table->increments('royalty_fee_log_id');
            $table->unsignedInteger('royalty_fee_log_value')->default(0);
            $table->enum('royalty_fee_log_type', ['in', 'out'])->default('out');
            $table->mediumText('royalty_fee_log_note')->nullable();
            $table->dateTime('royalty_fee_log_input_datetime')->index();
            $table->unsignedInteger('royalty_fee_log_input_administrator_id')->nullable();
        });
        Schema::create('report_royalty_fee_log_monthly', function (Blueprint $table) {
            $table->increments('royalty_fee_log_monthly_id');
            $table->date('royalty_fee_log_monthly_year_month')->unique('maintenance_month_unique');
            foreach (['value_in', 'value_out', 'min', 'bill', 'paid', 'unpaid'] as $field) {
                $table->unsignedInteger('royalty_fee_log_monthly_'.$field)->default(0);
            }
            $table->enum('royalty_fee_log_monthly_status', ['paid', 'unpaid'])->default('unpaid');
            $table->bigInteger('royalty_fee_log_monthly_balance')->default(0);
            $table->unsignedBigInteger('royalty_fee_log_monthly_turnover')->default(0);
            $table->unsignedBigInteger('royalty_fee_log_monthly_threshold')->default(0);
            $table->unsignedTinyInteger('royalty_fee_log_monthly_percentage')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('report_royalty_fee_log_monthly');
        Schema::dropIfExists('report_royalty_fee_log');
        Schema::dropIfExists('report_royalty_fee');
    }
};
