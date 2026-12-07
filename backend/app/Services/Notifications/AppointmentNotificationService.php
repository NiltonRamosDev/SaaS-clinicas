<?php

namespace App\Services\Notifications;

use App\Jobs\SendNotificationJob;
use App\Models\Appointment;
use App\Models\NotificationLog;
use App\Support\TenantContext;
use Illuminate\Support\Carbon;
use Throwable;

class AppointmentNotificationService
{
    /** @var array<string, NotificationChannel> */
    private array $channels;

    public function __construct(MailChannel $mail, WhatsAppChannel $whatsapp)
    {
        $this->channels = [];

        if (config('notifications.channels.mail')) {
            $this->channels[$mail->name()] = $mail;
        }

        if (config('notifications.channels.whatsapp')) {
            $this->channels[$whatsapp->name()] = $whatsapp;
        }
    }

    /**
     * Gera (de forma idempotente) os registros de notificação de um agendamento
     * para cada canal ativo e os envia à fila. Nunca lança exceção ao chamador.
     *
     * @return array<int, NotificationLog> registros novos criados nesta chamada
     */
    public function notify(Appointment $appointment, string $type): array
    {
        try {
            return $this->createLogs($appointment, $type);
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * Executa a entrega de um registro. Falhas são gravadas no log (status "failed").
     */
    public function deliver(NotificationLog $log): NotificationLog
    {
        if ($log->status === NotificationLog::STATUS_SENT || $log->status === NotificationLog::STATUS_SKIPPED) {
            return $log;
        }

        $channel = $this->channels[$log->channel] ?? null;
        $log->attempts = $log->attempts + 1;

        if ($channel === null) {
            $log->status = NotificationLog::STATUS_FAILED;
            $log->error = "Canal '{$log->channel}' está desativado.";
            $log->save();

            return $log;
        }

        try {
            $channel->send($log);
            $log->status = NotificationLog::STATUS_SENT;
            $log->sent_at = now();
            $log->error = null;
        } catch (Throwable $e) {
            $log->status = NotificationLog::STATUS_FAILED;
            $log->error = mb_substr($e->getMessage(), 0, 500);
        }

        $log->save();

        return $log;
    }

    public function retry(NotificationLog $log): NotificationLog
    {
        if ($log->status !== NotificationLog::STATUS_FAILED) {
            return $log;
        }

        return $this->deliver($log);
    }

    public function enabledChannels(): array
    {
        return array_keys($this->channels);
    }

    private function createLogs(Appointment $appointment, string $type): array
    {
        $appointment->loadMissing(['patient', 'professional', 'service', 'unit']);
        $patient = $appointment->patient;
        $created = [];

        if (!$patient) {
            return [];
        }

        [$subject, $body] = $this->compose($type, $appointment);

        foreach ($this->channels as $name => $channel) {
            $key = $this->dedupeKey($type, $appointment, $name);

            if (NotificationLog::query()->where('dedupe_key', $key)->exists()) {
                continue;
            }

            $recipient = $channel->recipientFor($patient);
            $status = NotificationLog::STATUS_PENDING;
            $error = null;

            if (!$patient->accepts_notifications) {
                $status = NotificationLog::STATUS_SKIPPED;
                $error = 'Paciente não autorizou o recebimento de notificações.';
            } elseif ($recipient === null) {
                $status = NotificationLog::STATUS_SKIPPED;
                $error = $name === 'mail' ? 'Paciente sem e-mail cadastrado.' : 'Paciente sem telefone válido.';
            }

            $log = NotificationLog::create([
                'unit_id' => $appointment->unit_id,
                'appointment_id' => $appointment->id,
                'patient_id' => $patient->id,
                'type' => $type,
                'channel' => $name,
                'recipient' => $recipient,
                'subject' => $subject,
                'body' => $body,
                'status' => $status,
                'error' => $error,
                'attempts' => 0,
                'dedupe_key' => $key,
            ]);

            if ($status === NotificationLog::STATUS_PENDING) {
                SendNotificationJob::dispatch(app(TenantContext::class)->organization()->id, $log->id);
            }

            $created[] = $log;
        }

        return $created;
    }

    private function dedupeKey(string $type, Appointment $appointment, string $channel): string
    {
        // O lembrete depende do horário: se o agendamento mudar de horário, um novo lembrete é permitido.
        $suffix = $type === NotificationLog::TYPE_REMINDER
            ? ':' . $appointment->starts_at?->timestamp
            : '';

        return "{$type}:{$appointment->id}:{$channel}{$suffix}";
    }

    /**
     * @return array{0: string, 1: string} [assunto, corpo]
     */
    private function compose(string $type, Appointment $appointment): array
    {
        $tz = config('notifications.timezone', 'America/Sao_Paulo');
        $start = $appointment->starts_at instanceof Carbon
            ? $appointment->starts_at->copy()->setTimezone($tz)
            : Carbon::parse($appointment->starts_at)->setTimezone($tz);

        $clinic = app(TenantContext::class)->organization()->name;
        $patientName = $appointment->patient->social_name ?: $appointment->patient->name;
        $date = $start->format('d/m/Y');
        $time = $start->format('H:i');
        $professional = $appointment->professional?->name ?? 'a definir';
        $service = $appointment->service?->name ?? 'Consulta';
        $unit = $appointment->unit?->name ?? $clinic;

        $details = "Data: {$date} às {$time}\nProfissional: {$professional}\nServiço: {$service}\nLocal: {$unit}";

        return match ($type) {
            NotificationLog::TYPE_CREATED => [
                "Consulta agendada - {$clinic}",
                "Olá, {$patientName}!\n\nSua consulta foi agendada.\n\n{$details}\n\nEm caso de imprevisto, entre em contato com a clínica para remarcar ou cancelar.\n\n{$clinic}",
            ],
            NotificationLog::TYPE_CONFIRMED => [
                "Consulta confirmada - {$clinic}",
                "Olá, {$patientName}!\n\nSua presença está confirmada.\n\n{$details}\n\nTe esperamos!\n\n{$clinic}",
            ],
            NotificationLog::TYPE_REMINDER => [
                "Lembrete de consulta - {$clinic}",
                "Olá, {$patientName}!\n\nLembramos que você tem uma consulta em breve.\n\n{$details}\n\nCaso não possa comparecer, avise a clínica com antecedência.\n\n{$clinic}",
            ],
            NotificationLog::TYPE_CANCELLED => [
                "Consulta cancelada - {$clinic}",
                "Olá, {$patientName}!\n\nSua consulta foi cancelada.\n\n{$details}"
                    . ($appointment->cancellation_reason ? "\nMotivo: {$appointment->cancellation_reason}" : '')
                    . "\n\nPara reagendar, entre em contato com a clínica.\n\n{$clinic}",
            ],
            NotificationLog::TYPE_RESCHEDULED => [
                "Consulta remarcada - {$clinic}",
                "Olá, {$patientName}!\n\nSua consulta foi remarcada para um novo horário.\n\n{$details}\n\n{$clinic}",
            ],
            default => ["Aviso - {$clinic}", "Olá, {$patientName}!\n\n{$details}\n\n{$clinic}"],
        };
    }
}
