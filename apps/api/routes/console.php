<?php

use App\Models\LoginEvent;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('sanctum:prune-expired --hours=24')->daily();

Schedule::call(function () {
    LoginEvent::query()
        ->where('created_at', '<', now()->subDays(max(30, (int) config('security.login_history_days'))))
        ->delete();
})->daily()->name('prune-login-history');
