<?php

namespace App\Services\Notifications;

use App\Models\NotificationLog;
use App\Models\Patient;
use Illuminate\Support\Facades\Mail;

class MailChannel implements NotificationChannel
{
    public function name(): string
    {
        return 'mail';
    }

    public function recipientFor(Patient $patient): ?string
    {
        $email = trim((string) $patient->email);

        return $email !== '' ? $email : null;
    }

    public function send(NotificationLog $log): void
    {
        Mail::html(nl2br(e($log->body)), function ($message) use ($log) {
            $message->to($log->recipient)->subject($log->subject);
        });
    }
}
