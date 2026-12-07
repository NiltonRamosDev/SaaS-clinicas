<?php

namespace App\Services\Notifications;

use App\Models\NotificationLog;
use App\Models\Patient;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Canal de WhatsApp (ponto de extensão).
 *
 * Não há provedor real integrado: o envio efetivo exige aprovação e contratação
 * da WhatsApp Business API. Enquanto isso, o driver "log" apenas registra a
 * mensagem em log (homologação) e qualquer outro driver falha explicitamente,
 * para que nenhuma mensagem seja dada como entregue sem que tenha sido.
 */
class WhatsAppChannel implements NotificationChannel
{
    public function name(): string
    {
        return 'whatsapp';
    }

    public function recipientFor(Patient $patient): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $patient->phone);

        if ($digits === '' || strlen($digits) < 10) {
            return null;
        }

        return str_starts_with($digits, '55') ? $digits : '55' . $digits;
    }

    public function send(NotificationLog $log): void
    {
        $driver = config('notifications.whatsapp.driver', 'log');

        if ($driver === 'log') {
            Log::info('[WhatsApp simulado] Mensagem não enviada a provedor real.', [
                'to' => $log->recipient,
                'body' => $log->body,
            ]);

            return;
        }

        throw new RuntimeException(
            "Driver de WhatsApp '{$driver}' não implementado. Requer provedor aprovado (WhatsApp Business API)."
        );
    }
}
