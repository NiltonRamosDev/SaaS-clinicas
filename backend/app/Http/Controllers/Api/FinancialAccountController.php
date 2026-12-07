<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FinancialAccount;
use App\Services\FinancialService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FinancialAccountController extends Controller
{
    public function __construct(
        private FinancialService $financialService
    ) {}

    public function index(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['nullable', Rule::in([FinancialAccount::TYPE_RECEIVABLE, FinancialAccount::TYPE_PAYABLE])],
            'status' => ['nullable', Rule::in(['pending', 'partial', 'paid', 'overdue', 'cancelled'])],
            'unit_id' => ['nullable', 'integer'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = FinancialAccount::query()->with([
            'unit:id,name',
            'patient:id,name,cpf',
            'professional:id,name',
            'appointment:id,starts_at,status',
            'transactions.paymentMethod:id,name,type',
        ]);

        $unitId = $validated['unit_id'] ?? ($tenantContext->hasUnit() ? $tenantContext->unit()->id : null);
        if ($unitId !== null) {
            $query->where('unit_id', (int) $unitId);
        }

        if (!empty($validated['type'])) {
            $query->where('type', $validated['type']);
        }

        if (!empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (!empty($validated['start_date'])) {
            $query->where('due_date', '>=', $validated['start_date']);
        }

        if (!empty($validated['end_date'])) {
            $query->where('due_date', '<=', $validated['end_date']);
        }

        if (!empty($validated['search'])) {
            $term = '%' . mb_strtolower($validated['search']) . '%';
            $query->where(function ($sub) use ($term) {
                $sub->whereRaw('LOWER(description) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(category) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(counterparty_name, \'\')) LIKE ?', [$term]);
            });
        }

        return response()->json(
            $query->orderBy('due_date')->orderByDesc('id')->paginate($validated['per_page'] ?? 25)
        );
    }

    public function store(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $validated = $request->validate([
            'unit_id' => ['nullable', 'integer'],
            'type' => ['required', Rule::in([FinancialAccount::TYPE_RECEIVABLE, FinancialAccount::TYPE_PAYABLE])],
            'category' => ['required', 'string', 'max:80'],
            'description' => ['required', 'string', 'max:255'],
            'patient_id' => ['nullable', 'integer'],
            'appointment_id' => ['nullable', 'integer'],
            'professional_id' => ['nullable', 'integer'],
            'counterparty_name' => ['nullable', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'fine_amount' => ['nullable', 'numeric', 'min:0'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $validated['unit_id'] ??= $tenantContext->hasUnit() ? $tenantContext->unit()->id : null;
        if (!$validated['unit_id']) {
            return response()->json([
                'message' => 'Selecione uma unidade para o lançamento financeiro.',
                'errors' => ['unit_id' => ['A unidade é obrigatória.']],
            ], 422);
        }

        $account = $this->financialService->createAccount($validated, $request->user());

        return response()->json(
            $account->load(['unit:id,name', 'patient:id,name,cpf', 'professional:id,name', 'transactions']),
            201
        );
    }

    public function show(int $financialAccount): JsonResponse
    {
        $record = FinancialAccount::findOrFail($financialAccount);

        return response()->json(
            $record->load([
                'unit:id,name',
                'patient:id,name,cpf',
                'professional:id,name',
                'appointment:id,starts_at,status',
                'transactions.paymentMethod:id,name,type',
            ])
        );
    }

    public function update(Request $request, int $financialAccount): JsonResponse
    {
        $record = FinancialAccount::findOrFail($financialAccount);

        $validated = $request->validate([
            'unit_id' => ['sometimes', 'integer'],
            'category' => ['sometimes', 'string', 'max:80'],
            'description' => ['sometimes', 'string', 'max:255'],
            'counterparty_name' => ['nullable', 'string', 'max:150'],
            'amount' => ['sometimes', 'numeric', 'min:0.01'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'fine_amount' => ['nullable', 'numeric', 'min:0'],
            'due_date' => ['sometimes', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        return response()->json(
            $this->financialService->updateAccount($record, $validated, $request->user())
        );
    }

    public function cancel(Request $request, int $financialAccount): JsonResponse
    {
        $record = FinancialAccount::findOrFail($financialAccount);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json(
            $this->financialService->cancelAccount($record, $request->user(), $validated['reason'] ?? null)
        );
    }

    public function settle(Request $request, int $financialAccount): JsonResponse
    {
        $record = FinancialAccount::findOrFail($financialAccount);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_method_id' => ['nullable', 'integer'],
            'paid_at' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $transaction = $this->financialService->settleAccount($record, $validated, $request->user());

        return response()->json($transaction, 201);
    }
}
