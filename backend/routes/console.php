<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Lembretes de consulta (requer o scheduler: php artisan schedule:work / cron * * * * *)
Schedule::command('notifications:send-reminders')->hourly()->withoutOverlapping();

// Verificação diária de faturas vencidas, inadimplência e trials expirados
Schedule::command('subscriptions:process-billing')->dailyAt('02:00')->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
