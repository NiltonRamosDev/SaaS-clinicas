<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\AsaasBillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AsaasWebhookController extends Controller
{
    public function __construct(
        private AsaasBillingService $billingService
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $expectedToken = trim((string) config('asaas.webhook_token'));
        $providedToken = trim((string) $request->header('asaas-access-token', ''));

        if ($expectedToken === '' || !hash_equals($expectedToken, $providedToken)) {
            return response()->json(['message' => 'Token de webhook inválido.'], 401);
        }

        $result = $this->billingService->handleWebhook($request->all());

        return response()->json($result);
    }
}
