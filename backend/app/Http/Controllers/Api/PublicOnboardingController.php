<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\User;
use App\Services\FinancialService;
use App\Services\OrganizationProvisioningService;
use App\Support\TenantContext;
use App\Support\TenantUserPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PublicOnboardingController extends Controller
{
    public function __construct(
        private OrganizationProvisioningService $provisioningService,
        private FinancialService $financialService,
        private TenantContext $tenantContext
    ) {}

    public function plans(): JsonResponse
    {
        $plans = Plan::query()
            ->where('status', 'active')
            ->orderBy('price_monthly')
            ->get([
                'id',
                'name',
                'slug',
                'description',
                'price_monthly',
                'price_yearly',
                'max_users',
                'max_units',
                'trial_days',
                'features',
                'is_default',
            ]);

        return response()->json(['data' => $plans]);
    }

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'clinic_name' => ['required', 'string', 'max:120'],
            'unit_name' => ['nullable', 'string', 'max:120'],
            'document' => ['nullable', 'string', 'max:20'],
            'phone' => ['nullable', 'string', 'max:30'],
            'owner_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'plan_slug' => ['nullable', 'string', 'exists:plans,slug'],
        ], [
            'clinic_name.required' => 'Informe o nome da clínica.',
            'owner_name.required' => 'Informe o nome do responsável.',
            'email.unique' => 'Este e-mail já está cadastrado.',
            'password.min' => 'A senha deve ter pelo menos 8 caracteres.',
            'password.confirmed' => 'A confirmação de senha não confere.',
        ]);

        $plan = !empty($validated['plan_slug'])
            ? Plan::query()->where('slug', $validated['plan_slug'])->where('status', 'active')->first()
            : null;

        $owner = DB::transaction(function () use ($validated, $plan) {
            $baseSlug = Str::slug($validated['clinic_name']) ?: 'clinica';
            $slug = $baseSlug;
            while (Organization::query()->where('slug', $slug)->exists()) {
                $slug = $baseSlug . '-' . Str::lower(Str::random(4));
            }

            $organization = $this->provisioningService->create([
                'name' => $validated['clinic_name'],
                'slug' => $slug,
                'document' => $validated['document'] ?? null,
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'status' => 'active',
            ]);

            return $this->tenantContext->runForOrganization($organization, function () use ($organization, $validated, $plan) {
                if ($plan) {
                    $sub = Subscription::query()->where('organization_id', $organization->id)->first();
                    if ($sub) {
                        $trialDays = max(1, (int) $plan->trial_days);
                        $now = now();
                        $sub->update([
                            'plan_id' => $plan->id,
                            'trial_ends_at' => $now->copy()->addDays($trialDays),
                            'current_period_start' => $now,
                            'current_period_end' => $now->copy()->addDays($trialDays),
                        ]);
                    }
                }

                $unit = Unit::create([
                    'name' => trim((string) ($validated['unit_name'] ?? '')) ?: 'Unidade Matriz',
                    'code' => 'MATRIZ',
                    'status' => 'active',
                ]);

                $ownerRole = Role::query()
                    ->where('organization_id', $organization->id)
                    ->where('slug', 'owner')
                    ->firstOrFail();

                $owner = User::create([
                    'organization_id' => $organization->id,
                    'name' => $validated['owner_name'],
                    'email' => $validated['email'],
                    'password' => $validated['password'],
                    'role' => $ownerRole->slug,
                    'role_id' => $ownerRole->id,
                    'status' => 'active',
                ]);

                $owner->syncUnits([$unit->id]);
                $this->financialService->seedDefaultPaymentMethods();

                return $owner;
            });
        });

        Auth::guard('web')->login($owner);
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return response()->json([
            'message' => 'Conta criada com sucesso! Seu período de teste gratuito foi iniciado.',
            'user' => TenantUserPayload::build($owner),
        ], 201);
    }
}
