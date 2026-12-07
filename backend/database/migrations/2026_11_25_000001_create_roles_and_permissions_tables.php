<?php

use App\Support\RoleCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('label', 150);
            $table->string('module', 60)->index();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('slug', 60);
            $table->string('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['id', 'organization_id']);
            $table->unique(['organization_id', 'slug']);
            $table->index(['organization_id', 'status']);
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->foreignId('organization_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->foreignId('role_id');
            $table->foreignId('permission_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['organization_id', 'role_id', 'permission_id']);

            $table->foreign(['role_id', 'organization_id'], 'permission_role_role_organization_fk')
                ->references(['id', 'organization_id'])
                ->on('roles')
                ->cascadeOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('status', 20)->default('active')->after('role');
            $table->boolean('is_super_admin')->default(false)->after('status');
            $table->foreignId('role_id')->nullable()->after('role');

            $table->index(['organization_id', 'status']);

            $table->foreign(['role_id', 'organization_id'], 'users_role_organization_fk')
                ->references(['id', 'organization_id'])
                ->on('roles')
                ->restrictOnDelete();
        });

        $this->seedPermissionsAndBackfillOrganizations();
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign('users_role_organization_fk');
            $table->dropIndex(['organization_id', 'status']);
            $table->dropColumn(['role_id', 'status', 'is_super_admin']);
        });

        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }

    private function seedPermissionsAndBackfillOrganizations(): void
    {
        $now = now();
        $permissionIdsByName = [];

        foreach (RoleCatalog::permissions() as $permission) {
            $id = DB::table('permissions')->insertGetId([
                'name' => $permission['name'],
                'label' => $permission['label'],
                'module' => $permission['module'],
                'description' => $permission['description'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $permissionIdsByName[$permission['name']] = $id;
        }

        $organizations = DB::table('organizations')->select('id')->get();

        foreach ($organizations as $organization) {
            $roleIdsBySlug = [];

            foreach (RoleCatalog::defaultRoles() as $slug => $roleDefinition) {
                $roleId = DB::table('roles')->insertGetId([
                    'organization_id' => $organization->id,
                    'name' => $roleDefinition['name'],
                    'slug' => $slug,
                    'description' => $roleDefinition['description'],
                    'is_system' => $roleDefinition['is_system'],
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $roleIdsBySlug[$slug] = $roleId;

                $permissionNames = $roleDefinition['permissions'] === '*'
                    ? array_keys($permissionIdsByName)
                    : $roleDefinition['permissions'];

                $pivotRows = [];

                foreach ($permissionNames as $permissionName) {
                    if (!isset($permissionIdsByName[$permissionName])) {
                        continue;
                    }

                    $pivotRows[] = [
                        'organization_id' => $organization->id,
                        'role_id' => $roleId,
                        'permission_id' => $permissionIdsByName[$permissionName],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($pivotRows !== []) {
                    DB::table('permission_role')->insert($pivotRows);
                }
            }

            $users = DB::table('users')
                ->where('organization_id', $organization->id)
                ->select('id', 'role')
                ->get();

            foreach ($users as $user) {
                $roleId = $roleIdsBySlug[$user->role] ?? $roleIdsBySlug['staff'] ?? null;

                if ($roleId !== null) {
                    DB::table('users')
                        ->where('id', $user->id)
                        ->update(['role_id' => $roleId]);
                }
            }
        }
    }
};
