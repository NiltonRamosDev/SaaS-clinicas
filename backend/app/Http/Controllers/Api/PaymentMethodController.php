<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PaymentMethod;
use App\Services\FinancialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaymentMethodController extends Controller
{
    public function __construct(
        private FinancialService $financialService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->financialService->seedDefaultPaymentMethods();

        $query = PaymentMethod::query()->orderBy('name');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return response()->json([
            'data' => $query->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(PaymentMethod::TYPES)],
            'fee_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'settlement_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        $exists = PaymentMethod::query()->where('name', $validated['name'])->exists();
        if ($exists) {
            return response()->json([
                'message' => 'Já existe uma forma de pagamento com este nome.',
                'errors' => ['name' => ['Já existe uma forma de pagamento com este nome.']],
            ], 422);
        }

        $method = PaymentMethod::create([
            'name' => $validated['name'],
            'type' => $validated['type'],
            'fee_percent' => $validated['fee_percent'] ?? 0,
            'settlement_days' => $validated['settlement_days'] ?? 0,
            'status' => $validated['status'] ?? 'active',
        ]);

        return response()->json($method, 201);
    }

    public function update(Request $request, int $paymentMethod): JsonResponse
    {
        $record = PaymentMethod::findOrFail($paymentMethod);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:80'],
            'type' => ['sometimes', 'required', Rule::in(PaymentMethod::TYPES)],
            'fee_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'settlement_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        if (!empty($validated['name'])) {
            $exists = PaymentMethod::query()
                ->where('name', $validated['name'])
                ->where('id', '!=', $record->id)
                ->exists();
            if ($exists) {
                return response()->json([
                    'message' => 'Já existe uma forma de pagamento com este nome.',
                    'errors' => ['name' => ['Já existe uma forma de pagamento com este nome.']],
                ], 422);
            }
        }

        $record->update($validated);

        return response()->json($record);
    }
}
