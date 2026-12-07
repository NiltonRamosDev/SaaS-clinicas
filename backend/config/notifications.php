<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Canais de notificação
    |--------------------------------------------------------------------------
    | O e-mail é o canal padrão. O WhatsApp permanece DESLIGADO até que haja
    | aprovação formal e contratação de um provedor (WhatsApp Business API).
    */
    'channels' => [
        'mail' => (bool) env('NOTIFY_MAIL_ENABLED', true),
        'whatsapp' => (bool) env('NOTIFY_WHATSAPP_ENABLED', false),
    ],

    // Antecedência (em horas) para o envio do lembrete de consulta.
    'reminder_hours_before' => (int) env('NOTIFY_REMINDER_HOURS', 24),

    // Fuso usado para exibir data/hora nas mensagens ao paciente.
    'timezone' => env('NOTIFY_TIMEZONE', 'America/Sao_Paulo'),

    'whatsapp' => [
        // "log": apenas registra em log (homologação). Outros drivers exigem implementação.
        'driver' => env('WHATSAPP_DRIVER', 'log'),
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
    ],
];
