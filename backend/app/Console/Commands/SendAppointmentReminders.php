<?php

namespace App\Console\Commands;

use App\Models\Appointment;
use App\Models\NotificationLog;
use App\Models\Organization;
use App\Services\Notifications\AppointmentNotificationService;
use App\Support\TenantContext;
use Illuminate\Console\Command;

class SendAppointmentReminders extends Command
{
    protected $signature = 'notifications:send-reminders {--hours= : Antecedência em horas (padrão: config notifications.reminder_hours_before)}';

    protected $description = 'Envia lembretes de consultas próximas (idempotente, por organização).';

    public function handle(TenantContext $tenantContext, AppointmentNotificationService $service): int
    {
        $hours = (int) ($this->option('hours') ?: config('notifications.reminder_hours_before'));
        $total = 0;

        Organization::query()->where('status', 'active')->orderBy('id')->each(
            function (Organization $organization) use ($tenantContext, $service, $hours, &$total) {
                $tenantContext->runForOrganization($organization, function () use ($service, $hours, &$total) {
                    Appointment::query()
                        ->whereIn('status', [Appointment::STATUS_SCHEDULED, Appointment::STATUS_CONFIRMED])
                        ->whereBetween('starts_at', [now(), now()->addHours($hours)])
                        ->get()
                        ->each(function (Appointment $appointment) use ($service, &$total) {
                            $total += count($service->notify($appointment, NotificationLog::TYPE_REMINDER));
                        });
                });
            }
        );

        $this->info("Lembretes gerados: {$total}");

        return self::SUCCESS;
    }
}
