<?php

use App\Models\CbtSession;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('cbt:auto-submit-expired', function () {
    $count = CbtSession::autoSubmitExpiredSessions();
    $this->info("Auto-submitted {$count} expired CBT session(s).");
})->purpose('Auto-submit expired ongoing CBT sessions');

Schedule::command('cbt:auto-submit-expired')->everyMinute()->withoutOverlapping();
