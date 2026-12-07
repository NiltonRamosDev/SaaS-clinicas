<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_user', function (Blueprint $table) {
            $table->foreignId('organization_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('user_id');

            $table->foreignId('unit_id');

            $table->timestamps();

            $table->primary([
                'organization_id',
                'user_id',
                'unit_id',
            ]);

            $table->foreign(
                ['user_id', 'organization_id'],
                'unit_user_user_organization_fk'
            )->references(['id', 'organization_id'])
                ->on('users')
                ->cascadeOnDelete();

            $table->foreign(
                ['unit_id', 'organization_id'],
                'unit_user_unit_organization_fk'
            )->references(['id', 'organization_id'])
                ->on('units')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_user');
    }
};
