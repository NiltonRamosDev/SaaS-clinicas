<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ManagementReportService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ManagementReportController extends Controller
{
    public function __construct(
        private ManagementReportService $reportService
    ) {}

    public function overview(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $filters = $this->validatedFilters($request, $tenantContext);
        $user = $request->user();

        $canViewRevenue = $user->hasAnyPermission([
            'reports.view',
            'finance.reports',
            'finance.view',
        ]);

        return response()->json(
            $this->reportService->overview($filters, $canViewRevenue)
        );
    }

    public function occupancy(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $filters = $this->validatedFilters($request, $tenantContext);

        return response()->json([
            'period' => [
                'start_date' => $filters['start_date'] ?? now()->startOfMonth()->format('Y-m-d'),
                'end_date' => $filters['end_date'] ?? now()->endOfMonth()->format('Y-m-d'),
                'unit_id' => $filters['unit_id'] ?? null,
            ],
            'data' => $this->reportService->occupancyReport($filters),
        ]);
    }

    public function units(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $filters = $this->validatedFilters($request, $tenantContext);
        $canViewRevenue = $request->user()->hasAnyPermission([
            'reports.view',
            'finance.reports',
            'finance.view',
        ]);

        return response()->json([
            'period' => [
                'start_date' => $filters['start_date'] ?? now()->startOfMonth()->format('Y-m-d'),
                'end_date' => $filters['end_date'] ?? now()->endOfMonth()->format('Y-m-d'),
                'unit_id' => $filters['unit_id'] ?? null,
            ],
            'data' => $this->reportService->unitsComparison($filters, $canViewRevenue),
        ]);
    }

    private function validatedFilters(Request $request, TenantContext $tenantContext): array
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'unit_id' => ['nullable', 'integer'],
        ]);

        if (!isset($validated['unit_id']) && $tenantContext->hasUnit() && !$request->boolean('consolidated')) {
            $validated['unit_id'] = $tenantContext->unit()->id;
        }

        return $validated;
    }
}
