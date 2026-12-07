<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();

            $table->foreignId('organization_id')
                ->constrained()
                ->restrictOnDelete();

            $table->string('name');
            $table->string('social_name')->nullable();

            // CPF armazenado somente com os 11 dígitos
            $table->char('cpf', 11)->nullable();

            $table->date('birth_date')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();

            $table->string('status', 20)->default('active');

            $table->timestamps();

            // Permite relacionamentos futuros com validação da organização
            $table->unique(['id', 'organization_id']);

            $table->index(['organization_id', 'status']);
        });

        // CPF único por organização, somente quando informado
        DB::statement("
            CREATE UNIQUE INDEX patients_organization_cpf_unique
            ON patients (organization_id, cpf)
            WHERE cpf IS NOT NULL
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};