<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id');
            $table->foreignId('patient_id');
            $table->foreignId('professional_id');
            $table->foreignId('service_id');
            $table->foreignId('room_id')->nullable();
            $table->foreignId('rescheduled_from_id')->nullable();

            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedInteger('duration_minutes');
            $table->string('status', 30)->default('scheduled');
            $table->text('notes')->nullable();
            $table->string('cancellation_reason', 255)->nullable();

            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->foreignId('created_by_user_id')->nullable();
            $table->foreignId('updated_by_user_id')->nullable();
            $table->timestamps();

            $table->unique(['id', 'organization_id']);
            $table->index(['organization_id', 'unit_id', 'starts_at']);
            $table->index(['organization_id', 'professional_id', 'starts_at', 'ends_at'], 'appointments_prof_window_idx');
            $table->index(['organization_id', 'room_id', 'starts_at', 'ends_at'], 'appointments_room_window_idx');
            $table->index(['organization_id', 'patient_id', 'starts_at']);
            $table->index(['organization_id', 'status']);

            $table->foreign(['unit_id', 'organization_id'], 'appointments_unit_org_fk')
                ->references(['id', 'organization_id'])->on('units')->restrictOnDelete();
            $table->foreign(['patient_id', 'organization_id'], 'appointments_patient_org_fk')
                ->references(['id', 'organization_id'])->on('patients')->restrictOnDelete();
            $table->foreign(['professional_id', 'organization_id'], 'appointments_prof_org_fk')
                ->references(['id', 'organization_id'])->on('professionals')->restrictOnDelete();
            $table->foreign(['service_id', 'organization_id'], 'appointments_service_org_fk')
                ->references(['id', 'organization_id'])->on('services')->restrictOnDelete();
            $table->foreign(['room_id', 'organization_id'], 'appointments_room_org_fk')
                ->references(['id', 'organization_id'])->on('rooms')->restrictOnDelete();
            $table->foreign(['created_by_user_id', 'organization_id'], 'appointments_creator_org_fk')
                ->references(['id', 'organization_id'])->on('users')->restrictOnDelete();
            $table->foreign(['updated_by_user_id', 'organization_id'], 'appointments_updater_org_fk')
                ->references(['id', 'organization_id'])->on('users')->restrictOnDelete();
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->foreign(['rescheduled_from_id', 'organization_id'], 'appointments_rescheduled_org_fk')
                ->references(['id', 'organization_id'])->on('appointments')->restrictOnDelete();
        });

        Schema::create('medical_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id');
            $table->foreignId('patient_id');
            $table->foreignId('professional_id');
            $table->foreignId('appointment_id')->nullable();

            $table->timestamp('recorded_at');
            $table->string('status', 20)->default('draft');

            $table->string('chief_complaint', 500)->nullable();
            $table->text('anamnesis')->nullable();
            $table->json('vital_signs')->nullable();
            $table->text('clinical_evolution')->nullable();
            $table->text('diagnosis')->nullable();
            $table->string('icd_code', 20)->nullable();
            $table->json('prescriptions')->nullable();
            $table->json('exam_requests')->nullable();
            $table->text('conduct_notes')->nullable();

            $table->foreignId('created_by_user_id');
            $table->foreignId('updated_by_user_id')->nullable();
            $table->foreignId('finalized_by_user_id')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();

            $table->unique(['id', 'organization_id']);
            $table->index(['organization_id', 'patient_id', 'recorded_at'], 'medical_records_patient_idx');
            $table->index(['organization_id', 'professional_id', 'recorded_at'], 'medical_records_prof_idx');
            $table->index(['organization_id', 'status']);

            $table->foreign(['unit_id', 'organization_id'], 'mr_unit_org_fk')
                ->references(['id', 'organization_id'])->on('units')->restrictOnDelete();
            $table->foreign(['patient_id', 'organization_id'], 'mr_patient_org_fk')
                ->references(['id', 'organization_id'])->on('patients')->restrictOnDelete();
            $table->foreign(['professional_id', 'organization_id'], 'mr_prof_org_fk')
                ->references(['id', 'organization_id'])->on('professionals')->restrictOnDelete();
            $table->foreign(['appointment_id', 'organization_id'], 'mr_appt_org_fk')
                ->references(['id', 'organization_id'])->on('appointments')->restrictOnDelete();
            $table->foreign(['created_by_user_id', 'organization_id'], 'mr_creator_org_fk')
                ->references(['id', 'organization_id'])->on('users')->restrictOnDelete();
            $table->foreign(['updated_by_user_id', 'organization_id'], 'mr_updater_org_fk')
                ->references(['id', 'organization_id'])->on('users')->restrictOnDelete();
            $table->foreign(['finalized_by_user_id', 'organization_id'], 'mr_finalizer_org_fk')
                ->references(['id', 'organization_id'])->on('users')->restrictOnDelete();
        });

        Schema::create('medical_record_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('medical_record_id');
            $table->foreignId('uploaded_by_user_id');

            $table->string('original_name', 255);
            $table->string('stored_path', 500);
            $table->string('disk', 30)->default('local');
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->string('category', 40)->default('outro');
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'medical_record_id']);

            $table->foreign(['medical_record_id', 'organization_id'], 'mra_record_org_fk')
                ->references(['id', 'organization_id'])->on('medical_records')->cascadeOnDelete();
            $table->foreign(['uploaded_by_user_id', 'organization_id'], 'mra_uploader_org_fk')
                ->references(['id', 'organization_id'])->on('users')->restrictOnDelete();
        });

        Schema::create('medical_record_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->nullable();
            $table->foreignId('medical_record_id')->nullable();
            $table->foreignId('patient_id')->nullable();
            $table->foreignId('user_id')->nullable();

            $table->string('action', 50);
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['organization_id', 'patient_id', 'created_at'], 'mraudit_patient_idx');
            $table->index(['organization_id', 'medical_record_id', 'created_at'], 'mraudit_record_idx');
            $table->index(['organization_id', 'action']);

            $table->foreign(['unit_id', 'organization_id'], 'mraudit_unit_org_fk')
                ->references(['id', 'organization_id'])->on('units')->restrictOnDelete();
            $table->foreign(['medical_record_id', 'organization_id'], 'mraudit_record_org_fk')
                ->references(['id', 'organization_id'])->on('medical_records')->restrictOnDelete();
            $table->foreign(['patient_id', 'organization_id'], 'mraudit_patient_org_fk')
                ->references(['id', 'organization_id'])->on('patients')->restrictOnDelete();
            $table->foreign(['user_id', 'organization_id'], 'mraudit_user_org_fk')
                ->references(['id', 'organization_id'])->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_record_audits');
        Schema::dropIfExists('medical_record_attachments');
        Schema::dropIfExists('medical_records');
        Schema::dropIfExists('appointments');
    }
};
