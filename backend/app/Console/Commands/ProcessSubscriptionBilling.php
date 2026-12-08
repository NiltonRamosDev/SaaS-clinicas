<?php

namespace App\Console\Commands;

use App\Services\SubscriptionService;
use Illuminate\Console\Command;

class ProcessSubscriptionBilling extends Command
{
    protected $signature = 'subscriptions:process-billing {--grace-days=7 : Dias de carência antes da suspensão automática}';

    protected $description = 'Atualiza faturas vencidas, marca assinaturas inadimplentes e suspende contas após carência.';

    public function handle(SubscriptionService $service): int
    {
        $graceDays = (int) $this->option('grace-days');
        $result = $service->processOverdueAndTrials($graceDays);

        $this->info(sprintf(
            'Faturas vencidas: %d | Assinaturas inadimplentes: %d | Assinaturas suspensas: %d',
            $result['invoices_marked_overdue'],
            $result['subscriptions_past_due'],
            $result['subscriptions_suspended']
        ));

        return self::SUCCESS;
    }
}
