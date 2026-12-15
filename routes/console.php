<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('telescope:prune --hours=48')->daily();
Schedule::command('maintenance:accrue')
    ->monthlyOn(1, '00:01')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->onOneServer();
Schedule::command('orders:expire-unpaid-distributor')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();
Schedule::command('media:prune-unused')
    ->dailyAt('01:30')
    ->withoutOverlapping()
    ->onOneServer();
Schedule::command('rewards:close-month')
    ->monthlyOn(1, '00:05')
    ->withoutOverlapping();
Schedule::command('members:apply-upgrade-downgrade')
    ->dailyAt('00:20')
    ->withoutOverlapping();
Schedule::command('supply-chain:sync --scheduled')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();
