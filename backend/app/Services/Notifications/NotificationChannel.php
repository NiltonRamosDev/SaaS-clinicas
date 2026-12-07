<?php

namespace App\Services\Notifications;

use App\Models\NotificationLog;
use App\Models\Patient;

interface NotificationChannel
{
    /** Identificador do canal (ex.: mail, whatsapp). */
    public function name(): string;

    /** Destinatário do paciente neste canal (e-mail, telefone...) ou null se indisponível. */
    public function recipientFor(Patient $patient): ?string;

    /**
     * Entrega a mensagem. Deve lançar exceção em caso de falha.
     */
    public function send(NotificationLog $log): void;
}
