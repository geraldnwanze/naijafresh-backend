<?php

use App\Models\ActivityLog;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('model:prune', ['--model' => [ActivityLog::class]])
    ->daily()
    ->description('Delete activity log rows older than the retention window');

Schedule::command('contributions:remind')
    ->dailyAt('08:00')
    ->timezone(config('naijafresh.timezone'))
    ->description('Remind customers of savings-plan installments that are due soon or overdue');

Schedule::command('payments:reconcile')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->description('Confirm card payments Paystack has settled that the site never heard about');
