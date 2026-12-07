<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FinancialTransaction;
use App\Services\FinancialService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinancialReportController extends Controller
{
    public function __construct(
        private FinancialService $financialService
    ) {}

    public function summary(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'unit_id' => ['nullable', 'integer'],
        ]);

        if (!isset($validated['unit_id']) && $tenantContext->hasUnit() && !$request->boolean('consolidated')) {
            $validated['unit_id'] = $tenantContext->unit()->id;
        }

        return response()->json($this->financialService->summaryReport($validated));
    }

    public function transactions(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'unit_id' => ['nullable', 'integer'],
            'type' => ['nullable', 'in:inflow,outflow'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = FinancialTransaction::query()->with([
            'unit:id,name',
            'paymentMethod:id,name,type',
            'account:id,type,category,description,patient_id,counterparty_name',
        ]);

        $unitId = $validated['unit_id']
            ?? ($tenantContext->hasUnit() && !$request->boolean('consolidated') ? $tenantContext->unit()->id : null);
        if ($unitId !== null) {
            $query->where('unit_id', (int) $unitId);
        }

        if (!empty($validated['type'])) {
            $query->where('type', $validated['type']);
        }

        if (!empty($validated['start_date'])) {
            $query->where('paid_at', '>=', $validated['start_date'] . ' 00:00:00');
        }

        if (!empty($validated['end_date'])) {
            $query->where('paid_at', '<=', $validated['end_date'] . ' 23:59:59');
        }

        return response()->json(
            $query->orderByDesc('paid_at')->paginate($validated['per_page'] ?? 30)
        );
    }
}
