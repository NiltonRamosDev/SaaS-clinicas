<?php

use App\Support\PostgresRls;
use App\Support\RoleCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $permissionIdsByName = DB::table('permissions')->pluck('id', 'name')->all();

        foreach (RoleCatalog::permissions() as $permission) {
            if (!isset($permissionIdsByName[$permission['name']])) {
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
        }

        PostgresRls::withoutRls(function () use ($permissionIdsByName, $now) {
            $organizations = DB::table('organizations')->select('id')->get();
            $defaultRoles = RoleCatalog::defaultRoles();

            foreach ($organizations as $organization) {
                foreach ($defaultRoles as $slug => $definition) {
                    $role = DB::table('roles')
                        ->where('organization_id', $organization->id)
                        ->where('slug', $slug)
                        ->first();

                    if (!$role) {
                        continue;
                    }

                    $desiredNames = $definition['permissions'] === '*'
                        ? array_keys($permissionIdsByName)
                        : $definition['permissions'];

                    $existingPermissionIds = DB::table('permission_role')
                        ->where('organization_id', $organization->id)
                        ->where('role_id', $role->id)
                        ->pluck('permission_id')
                        ->all();

                    $toInsert = [];
                    foreach ($desiredNames as $name) {
                        $permId = $permissionIdsByName[$name] ?? null;
                        if ($permId && str_starts_with($name, 'reports.') && !in_array($permId, $existingPermissionIds, true)) {
                            $toInsert[] = [
                                'organization_id' => $organization->id,
                                'role_id' => $role->id,
                                'permission_id' => $permId,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                    }

                    if ($toInsert !== []) {
                        DB::table('permission_role')->insert($toInsert);
                    }
                }
            }
        });
    }

    public function down(): void
    {
        $permId = DB::table('permissions')->where('name', 'reports.view')->value('id');
        if ($permId) {
            PostgresRls::withoutRls(function () use ($permId) {
                DB::table('permission_role')->where('permission_id', $permId)->delete();
            });
            DB::table('permissions')->where('id', $permId)->delete();
        }
    }
};
