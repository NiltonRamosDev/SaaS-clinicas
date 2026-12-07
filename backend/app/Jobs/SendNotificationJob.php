<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Models\Organization;
use App\Services\Notifications\AppointmentNotificationService;
use App\Support\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendNotificationJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $organizationId,
        public int $notificationLogId,
    ) {}

    public function handle(TenantContext $tenantContext, AppointmentNotificationService $service): void
    {
        $organization = Organization::query()->find($this->organizationId);

        if (!$organization) {
            return;
        }

        $tenantContext->runForOrganization($organization, function () use ($service) {
            $log = NotificationLog::query()->find($this->notificationLogId);

            if ($log) {
                $service->deliver($log);
            }
        });
    }
}
