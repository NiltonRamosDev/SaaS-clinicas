<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NotificationLog;
use App\Services\Notifications\AppointmentNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NotificationController extends Controller
{
    public function __construct(
        private AppointmentNotificationService $service
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'sent', 'failed', 'skipped'])],
            'channel' => ['nullable', Rule::in(['mail', 'whatsapp'])],
            'type' => ['nullable', Rule::in(NotificationLog::TYPES)],
            'appointment_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = NotificationLog::query()->with([
            'patient:id,name,social_name',
            'appointment:id,starts_at,status',
            'unit:id,name',
        ]);

        foreach (['status', 'channel', 'type', 'appointment_id'] as $filter) {
            if (!empty($validated[$filter])) {
                $query->where($filter, $validated[$filter]);
            }
        }

        $response = $query->orderByDesc('id')->paginate($validated['per_page'] ?? 25)->toArray();
        $response['channels_enabled'] = $this->service->enabledChannels();

        return response()->json($response);
    }

    public function retry(int $notification): JsonResponse
    {
        $log = NotificationLog::findOrFail($notification);

        if ($log->status !== NotificationLog::STATUS_FAILED) {
            return response()->json(['message' => 'Apenas notificações com falha podem ser reenviadas.'], 422);
        }

        return response()->json($this->service->retry($log)->load('patient:id,name,social_name'));
    }
}
