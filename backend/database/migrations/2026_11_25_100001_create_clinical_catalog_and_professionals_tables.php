<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('specialties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('code', 30)->nullable();
            $table->string('description')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['id', 'organization_id']);
            $table->unique(['organization_id', 'name']);
            $table->index(['organization_id', 'status']);
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('specialty_id')->nullable();
            $table->string('name', 180);
            $table->string('code', 30)->nullable();
            $table->string('description')->nullable();
            $table->unsignedInteger('duration_minutes')->default(30);
            $table->decimal('price', 10, 2)->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['id', 'organization_id']);
            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'status']);

            $table->foreign(['specialty_id', 'organization_id'], 'services_specialty_organization_fk')
                ->references(['id', 'organization_id'])
                ->on('specialties')
                ->restrictOnDelete();
        });

        Schema::create('service_unit', function (Blueprint $table) {
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id');
            $table->foreignId('unit_id');
            $table->timestamps();

            $table->primary(['organization_id', 'service_id', 'unit_id']);

            $table->foreign(['service_id', 'organization_id'], 'service_unit_service_organization_fk')
                ->references(['id', 'organization_id'])
                ->on('services')
                ->cascadeOnDelete();

            $table->foreign(['unit_id', 'organization_id'], 'service_unit_unit_organization_fk')
                ->references(['id', 'organization_id'])
                ->on('units')
                ->cascadeOnDelete();
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id');
            $table->string('name', 120);
            $table->string('code', 30)->nullable();
            $table->string('type', 40)->default('consultorio');
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->json('resources')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['id', 'organization_id']);
            $table->unique(['organization_id', 'unit_id', 'name']);
            $table->index(['organization_id', 'unit_id', 'status']);

            $table->foreign(['unit_id', 'organization_id'], 'rooms_unit_organization_fk')
                ->references(['id', 'organization_id'])
                ->on('units')
                ->cascadeOnDelete();
        });

        Schema::create('professionals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable();
            $table->string('name');
            $table->char('cpf', 11)->nullable();
            $table->string('council_type', 20);
            $table->string('council_number', 30);
            $table->char('council_state', 2);
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->unsignedInteger('appointment_interval_minutes')->default(30);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['id', 'organization_id']);
            $table->unique(['organization_id', 'council_type', 'council_number', 'council_state'], 'professionals_org_council_unique');
            $table->index(['organization_id', 'status']);

            $table->foreign(['user_id', 'organization_id'], 'professionals_user_organization_fk')
                ->references(['id', 'organization_id'])
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement('
            CREATE UNIQUE INDEX professionals_organization_cpf_unique
            ON professionals (organization_id, cpf)
            WHERE cpf IS NOT NULL
        ');

        DB::statement('
            CREATE UNIQUE INDEX professionals_organization_user_unique
            ON professionals (organization_id, user_id)
            WHERE user_id IS NOT NULL
        ');

        Schema::create('professional_specialty', function (Blueprint $table) {
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('professional_id');
            $table->foreignId('specialty_id');
            $table->timestamps();

            $table->primary(['organization_id', 'professional_id', 'specialty_id'], 'prof_spec_pk');

            $table->foreign(['professional_id', 'organization_id'], 'prof_spec_prof_org_fk')
                ->references(['id', 'organization_id'])
                ->on('professionals')
                ->cascadeOnDelete();

            $table->foreign(['specialty_id', 'organization_id'], 'prof_spec_spec_org_fk')
                ->references(['id', 'organization_id'])
                ->on('specialties')
                ->cascadeOnDelete();
        });

        Schema::create('professional_service', function (Blueprint $table) {
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('professional_id');
            $table->foreignId('service_id');
            $table->timestamps();

            $table->primary(['organization_id', 'professional_id', 'service_id'], 'prof_serv_pk');

            $table->foreign(['professional_id', 'organization_id'], 'prof_serv_prof_org_fk')
                ->references(['id', 'organization_id'])
                ->on('professionals')
                ->cascadeOnDelete();

            $table->foreign(['service_id', 'organization_id'], 'prof_serv_serv_org_fk')
                ->references(['id', 'organization_id'])
                ->on('services')
                ->cascadeOnDelete();
        });

        Schema::create('professional_unit', function (Blueprint $table) {
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('professional_id');
            $table->foreignId('unit_id');
            $table->timestamps();

            $table->primary(['organization_id', 'professional_id', 'unit_id'], 'prof_unit_pk');

            $table->foreign(['professional_id', 'organization_id'], 'prof_unit_prof_org_fk')
                ->references(['id', 'organization_id'])
                ->on('professionals')
                ->cascadeOnDelete();

            $table->foreign(['unit_id', 'organization_id'], 'prof_unit_unit_org_fk')
                ->references(['id', 'organization_id'])
                ->on('units')
                ->cascadeOnDelete();
        });

        Schema::create('professional_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('professional_id');
            $table->foreignId('unit_id');
            $table->unsignedTinyInteger('day_of_week');
            $table->string('start_time', 5);
            $table->string('end_time', 5);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index(['organization_id', 'professional_id', 'unit_id', 'day_of_week'], 'prof_sched_lookup_idx');

            $table->foreign(['professional_id', 'organization_id'], 'prof_sched_prof_org_fk')
                ->references(['id', 'organization_id'])
                ->on('professionals')
                ->cascadeOnDelete();

            $table->foreign(['unit_id', 'organization_id'], 'prof_sched_unit_org_fk')
                ->references(['id', 'organization_id'])
                ->on('units')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('professional_schedules');
        Schema::dropIfExists('professional_unit');
        Schema::dropIfExists('professional_service');
        Schema::dropIfExists('professional_specialty');
        Schema::dropIfExists('professionals');
        Schema::dropIfExists('rooms');
        Schema::dropIfExists('service_unit');
        Schema::dropIfExists('services');
        Schema::dropIfExists('specialties');
    }
};
