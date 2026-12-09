<?php

namespace App\Services\Billing;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class AsaasClient
{
    public function isEnabled(): bool
    {
        return (bool) config('asaas.enabled') && trim((string) config('asaas.api_key')) !== '';
    }

    public function createCustomer(array $payload): array
    {
        $response = $this->http()->post('/customers', $payload);

        return $this->decodeOrFail($response, 'criar cliente no Asaas');
    }

    public function createPayment(array $payload): array
    {
        $response = $this->http()->post('/payments', $payload);

        return $this->decodeOrFail($response, 'criar cobrança no Asaas');
    }

    public function getPixQrCode(string $paymentId): ?array
    {
        $response = $this->http()->get("/payments/{$paymentId}/pixQrCode");

        if (!$response->successful()) {
            return null;
        }

        return $response->json();
    }

    private function http(): PendingRequest
    {
        if (!$this->isEnabled()) {
            throw new RuntimeException('Integração Asaas não está habilitada ou ASAAS_API_KEY não foi configurada.');
        }

        return Http::baseUrl(rtrim((string) config('asaas.base_url'), '/'))
            ->timeout((int) config('asaas.timeout', 15))
            ->acceptJson()
            ->withHeaders([
                'access_token' => (string) config('asaas.api_key'),
                'User-Agent' => 'SaaS-Clinicas/1.0',
            ]);
    }

    private function decodeOrFail($response, string $action): array
    {
        if ($response->successful()) {
            return $response->json() ?? [];
        }

        $errors = $response->json('errors');
        $detail = is_array($errors) && isset($errors[0]['description'])
            ? $errors[0]['description']
            : $response->body();

        throw new RuntimeException("Falha ao {$action} (HTTP {$response->status()}): {$detail}");
    }
}
