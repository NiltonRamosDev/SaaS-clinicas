<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordAttachment;
use App\Services\MedicalRecordAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MedicalRecordAttachmentController extends Controller
{
    public const CATEGORIES = ['exame', 'receita', 'laudo', 'imagem', 'termo', 'outro'];

    public function __construct(
        private MedicalRecordAuditService $auditService
    ) {}

    public function store(Request $request, int $medicalRecord): JsonResponse
    {
        $record = MedicalRecord::findOrFail($medicalRecord);

        if ($record->isFinalized()) {
            return response()->json([
                'message' => 'Não é possível adicionar anexos a um prontuário finalizado.',
            ], 422);
        }

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg,webp,doc,docx'],
            'category' => ['nullable', Rule::in(self::CATEGORIES)],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $file = $request->file('file');
        $sha256 = hash_file('sha256', $file->getRealPath());
        $directory = "organizations/{$record->organization_id}/medical-records/{$record->id}";
        $storedPath = $file->store($directory, 'local');

        $attachment = DB::transaction(function () use ($request, $record, $validated, $file, $sha256, $storedPath) {
            $attachment = MedicalRecordAttachment::create([
                'medical_record_id' => $record->id,
                'uploaded_by_user_id' => $request->user()->id,
                'original_name' => $file->getClientOriginalName(),
                'stored_path' => $storedPath,
                'disk' => 'local',
                'mime_type' => $file->getClientMimeType() ?: 'application/octet-stream',
                'size_bytes' => $file->getSize(),
                'sha256' => $sha256,
                'category' => $validated['category'] ?? 'outro',
                'notes' => $validated['notes'] ?? null,
            ]);

            $this->auditService->log(
                $request,
                'attachment_uploaded',
                $record->unit_id,
                $record->patient_id,
                $record->id,
                [
                    'attachment_id' => $attachment->id,
                    'original_name' => $attachment->original_name,
                    'mime_type' => $attachment->mime_type,
                    'size_bytes' => $attachment->size_bytes,
                    'sha256' => $attachment->sha256,
                ]
            );

            return $attachment;
        });

        return response()->json([
            'message' => 'Anexo enviado com sucesso.',
            'data' => $attachment,
        ], 201);
    }

    public function download(Request $request, int $medicalRecord, int $attachment): StreamedResponse
    {
        $record = MedicalRecord::findOrFail($medicalRecord);
        $item = MedicalRecordAttachment::where('medical_record_id', $record->id)->findOrFail($attachment);

        if (!Storage::disk($item->disk)->exists($item->stored_path)) {
            abort(404, 'Arquivo não encontrado no armazenamento.');
        }

        $this->auditService->log(
            $request,
            'attachment_downloaded',
            $record->unit_id,
            $record->patient_id,
            $record->id,
            [
                'attachment_id' => $item->id,
                'original_name' => $item->original_name,
            ]
        );

        return Storage::disk($item->disk)->download($item->stored_path, $item->original_name);
    }

    public function destroy(Request $request, int $medicalRecord, int $attachment): JsonResponse
    {
        $record = MedicalRecord::findOrFail($medicalRecord);

        if ($record->isFinalized()) {
            return response()->json([
                'message' => 'Anexos de prontuário finalizado não podem ser removidos.',
            ], 422);
        }

        $item = MedicalRecordAttachment::where('medical_record_id', $record->id)->findOrFail($attachment);

        DB::transaction(function () use ($request, $record, $item) {
            $metadata = [
                'attachment_id' => $item->id,
                'original_name' => $item->original_name,
                'sha256' => $item->sha256,
            ];

            if (Storage::disk($item->disk)->exists($item->stored_path)) {
                Storage::disk($item->disk)->delete($item->stored_path);
            }

            $item->delete();

            $this->auditService->log(
                $request,
                'attachment_deleted',
                $record->unit_id,
                $record->patient_id,
                $record->id,
                $metadata
            );
        });

        return response()->json([
            'message' => 'Anexo removido com sucesso.',
        ]);
    }
}
