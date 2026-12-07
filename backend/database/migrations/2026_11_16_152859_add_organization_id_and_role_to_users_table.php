<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('organization_id')
                ->nullable()
                ->constrained()
                ->restrictOnDelete();

            $table->string('role', 30)->default('staff');

            $table->unique(['id', 'organization_id']);
            $table->index(['organization_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['organization_id']);
            $table->dropUnique(['users_id_organization_id_unique']);
            $table->dropIndex(['organization_id', 'role']);
            $table->dropColumn(['organization_id', 'role']);
        });
    }
};
