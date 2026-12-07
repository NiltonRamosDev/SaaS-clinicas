<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\Patient;
use App\Models\PaymentMethod;
use App\Models\Professional;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinancialService
{
    public function seedDefaultPaymentMethods(): void
    {
        if (PaymentMethod::query()->exists()) {
            return;
        }

        $defaults = [
            ['name' => 'Dinheiro', 'type' => 'cash', 'fee_percent' => 0, 'settlement_days' => 0],
            ['name' => 'PIX', 'type' => 'pix', 'fee_percent' => 0, 'settlement_days' => 0],
            ['name' => 'Cartão de Débito', 'type' => 'debit_card', 'fee_percent' => 1.50, 'settlement_days' => 1],
            ['name' => 'Cartão de Crédito', 'type' => 'credit_card', 'fee_percent' => 3.20, 'settlement_days' => 30],
            ['name' => 'Boleto Bancário', 'type' => 'boleto', 'fee_percent' => 0, 'settlement_days' => 2],
            ['name' => 'Transferência Bancária', 'type' => 'bank_transfer', 'fee_percent' => 0, 'settlement_days' => 1],
        ];

        foreach ($defaults as $method) {
            PaymentMethod::create([...$method, 'status' => 'active']);
        }
    }

    public function createAccount(array $data, User $user): FinancialAccount
    {
        $unit = Unit::query()->find($data['unit_id']);
        if (!$unit) {
            throw ValidationException::withMessages([
                'unit_id' => ['A unidade informada não pertence à organização atual.'],
            ]);
        }

        if (!empty($data['patient_id']) && !Patient::query()->where('id', $data['patient_id'])->exists()) {
            throw ValidationException::withMessages([
                'patient_id' => ['O paciente informado não pertence à organização atual.'],
            ]);
        }

        if (!empty($data['professional_id']) && !Professional::query()->where('id', $data['professional_id'])->exists()) {
            throw ValidationException::withMessages([
                'professional_id' => ['O profissional informado não pertence à organização atual.'],
            ]);
        }

        if (!empty($data['appointment_id'])) {
            $appointment = Appointment::query()->find($data['appointment_id']);
            if (!$appointment) {
                throw ValidationException::withMessages([
                    'appointment_id' => ['O agendamento informado não pertence à organização atual.'],
                ]);
            }
            $data['patient_id'] ??= $appointment->patient_id;
            $data['professional_id'] ??= $appointment->professional_id;
        }

        return FinancialAccount::create([
            'unit_id' => $unit->id,
            'type' => $data['type'],
            'category' => $data['category'],
            'description' => $data['description'],
            'patient_id' => $data['patient_id'] ?? null,
            'appointment_id' => $data['appointment_id'] ?? null,
            'professional_id' => $data['professional_id'] ?? null,
            'counterparty_name' => $data['counterparty_name'] ?? null,
            'amount' => $data['amount'],
            'discount_amount' => $data['discount_amount'] ?? 0,
            'fine_amount' => $data['fine_amount'] ?? 0,
            'paid_amount' => 0,
            'due_date' => $data['due_date'],
            'status' => $this->resolveOpenStatus($data['due_date']),
            'notes' => $data['notes'] ?? null,
            'created_by_user_id' => $user->id,
            'updated_by_user_id' => $user->id,
        ]);
    }

    public function updateAccount(FinancialAccount $account, array $data, User $user): FinancialAccount
    {
        if ($account->status === FinancialAccount::STATUS_CANCELLED) {
            throw ValidationException::withMessages([
                'status' => ['Não é possível editar uma conta cancelada.'],
            ]);
        }

        if (isset($data['unit_id']) && !Unit::query()->where('id', $data['unit_id'])->exists()) {
            throw ValidationException::withMessages([
                'unit_id' => ['A unidade informada não pertence à organização atual.'],
            ]);
        }

        $account->fill([
            'unit_id' => $data['unit_id'] ?? $account->unit_id,
            'category' => $data['category'] ?? $account->category,
            'description' => $data['description'] ?? $account->description,
            'counterparty_name' => array_key_exists('counterparty_name', $data) ? $data['counterparty_name'] : $account->counterparty_name,
            'amount' => $data['amount'] ?? $account->amount,
            'discount_amount' => $data['discount_amount'] ?? $account->discount_amount,
            'fine_amount' => $data['fine_amount'] ?? $account->fine_amount,
            'due_date' => $data['due_date'] ?? $account->due_date?->format('Y-m-d'),
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $account->notes,
            'updated_by_user_id' => $user->id,
        ]);

        if ($account->netTotal() < (float) $account->paid_amount) {
            throw ValidationException::withMessages([
                'amount' => ['O valor líquido da conta não pode ser menor que o valor já baixado.'],
            ]);
        }

        $account->status = $this->recalculateStatus($account);
        $account->save();

        return $account->fresh(['unit', 'patient', 'professional', 'appointment', 'transactions.paymentMethod']);
    }

    public function cancelAccount(FinancialAccount $account, User $user, ?string $reason = null): FinancialAccount
    {
        if ((float) $account->paid_amount > 0) {
            throw ValidationException::withMessages([
                'status' => ['Contas com recebimentos/pagamentos registrados não podem ser canceladas.'],
            ]);
        }

        $notes = $account->notes;
        if ($reason) {
            $notes = trim(($notes ? $notes . "\n" : '') . 'Cancelamento: ' . $reason);
        }

        $account->update([
            'status' => FinancialAccount::STATUS_CANCELLED,
            'notes' => $notes,
            'updated_by_user_id' => $user->id,
        ]);

        return $account->fresh();
    }

    public function settleAccount(FinancialAccount $account, array $data, User $user): FinancialTransaction
    {
        return DB::transaction(function () use ($account, $data, $user) {
            /** @var FinancialAccount $locked */
            $locked = FinancialAccount::query()->lockForUpdate()->findOrFail($account->id);

            if ($locked->status === FinancialAccount::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'status' => ['Não é possível baixar uma conta cancelada.'],
                ]);
            }

            if ($locked->status === FinancialAccount::STATUS_PAID) {
                throw ValidationException::withMessages([
                    'status' => ['Esta conta já está totalmente quitada.'],
                ]);
            }

            $remaining = $locked->remainingAmount();
            $amount = round((float) $data['amount'], 2);

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['O valor da baixa deve ser maior que zero.'],
                ]);
            }

            if ($amount > $remaining + 0.001) {
                throw ValidationException::withMessages([
                    'amount' => ["O valor informado (R$ {$amount}) excede o saldo em aberto (R$ {$remaining})."],
                ]);
            }

            $paymentMethod = null;
            if (!empty($data['payment_method_id'])) {
                $paymentMethod = PaymentMethod::query()->find($data['payment_method_id']);
                if (!$paymentMethod || $paymentMethod->status !== 'active') {
                    throw ValidationException::withMessages([
                        'payment_method_id' => ['Forma de pagamento inválida ou inativa.'],
                    ]);
                }
            }

            $txType = $locked->type === FinancialAccount::TYPE_RECEIVABLE
                ? FinancialTransaction::TYPE_INFLOW
                : FinancialTransaction::TYPE_OUTFLOW;

            $feeAmount = 0.0;
            if ($txType === FinancialTransaction::TYPE_INFLOW && $paymentMethod && (float) $paymentMethod->fee_percent > 0) {
                $feeAmount = round($amount * ((float) $paymentMethod->fee_percent / 100), 2);
            }
            $netAmount = round(max(0, $amount - $feeAmount), 2);
            $paidAt = !empty($data['paid_at']) ? Carbon::parse($data['paid_at']) : now();

            $transaction = FinancialTransaction::create([
                'unit_id' => $locked->unit_id,
                'financial_account_id' => $locked->id,
                'payment_method_id' => $paymentMethod?->id,
                'type' => $txType,
                'amount' => $amount,
                'fee_amount' => $feeAmount,
                'net_amount' => $netAmount,
                'paid_at' => $paidAt,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by_user_id' => $user->id,
            ]);

            $locked->paid_amount = round((float) $locked->paid_amount + $amount, 2);
            $locked->status = $this->recalculateStatus($locked);
            if ($locked->status === FinancialAccount::STATUS_PAID) {
                $locked->paid_at = $paidAt;
            }
            $locked->updated_by_user_id = $user->id;
            $locked->save();

            return $transaction->load(['paymentMethod:id,name,type', 'account']);
        });
    }

    public function summaryReport(array $filters): array
    {
        $startDate = $filters['start_date'] ?? now()->startOfMonth()->format('Y-m-d');
        $endDate = $filters['end_date'] ?? now()->endOfMonth()->format('Y-m-d');
        $unitId = !empty($filters['unit_id']) ? (int) $filters['unit_id'] : null;

        $txQuery = FinancialTransaction::query()
            ->whereBetween('paid_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);

        $accountQuery = FinancialAccount::query()
            ->where('status', '!=', FinancialAccount::STATUS_CANCELLED);

        if ($unitId !== null) {
            $txQuery->where('unit_id', $unitId);
            $accountQuery->where('unit_id', $unitId);
        }

        $transactions = $txQuery->with(['unit:id,name', 'paymentMethod:id,name,type'])->get();
        $accounts = $accountQuery->with('unit:id,name')->get();

        $totalInflow = round($transactions->where('type', FinancialTransaction::TYPE_INFLOW)->sum('amount'), 2);
        $totalInflowNet = round($transactions->where('type', FinancialTransaction::TYPE_INFLOW)->sum('net_amount'), 2);
        $totalFees = round($transactions->where('type', FinancialTransaction::TYPE_INFLOW)->sum('fee_amount'), 2);
        $totalOutflow = round($transactions->where('type', FinancialTransaction::TYPE_OUTFLOW)->sum('amount'), 2);

        $today = now()->format('Y-m-d');
        $openReceivables = $accounts->where('type', FinancialAccount::TYPE_RECEIVABLE)
            ->whereIn('status', [FinancialAccount::STATUS_PENDING, FinancialAccount::STATUS_PARTIAL, FinancialAccount::STATUS_OVERDUE]);
        $openPayables = $accounts->where('type', FinancialAccount::TYPE_PAYABLE)
            ->whereIn('status', [FinancialAccount::STATUS_PENDING, FinancialAccount::STATUS_PARTIAL, FinancialAccount::STATUS_OVERDUE]);

        $pendingReceivable = round($openReceivables->sum(fn (FinancialAccount $a) => $a->remainingAmount()), 2);
        $overdueReceivable = round($openReceivables->filter(fn (FinancialAccount $a) => $a->due_date?->format('Y-m-d') < $today)->sum(fn (FinancialAccount $a) => $a->remainingAmount()), 2);
        $pendingPayable = round($openPayables->sum(fn (FinancialAccount $a) => $a->remainingAmount()), 2);
        $overduePayable = round($openPayables->filter(fn (FinancialAccount $a) => $a->due_date?->format('Y-m-d') < $today)->sum(fn (FinancialAccount $a) => $a->remainingAmount()), 2);

        $cashFlowByDay = $transactions
            ->groupBy(fn (FinancialTransaction $tx) => $tx->paid_at->format('Y-m-d'))
            ->sortKeys()
            ->map(function ($dayTxs, string $date) {
                $inflow = round($dayTxs->where('type', FinancialTransaction::TYPE_INFLOW)->sum('amount'), 2);
                $outflow = round($dayTxs->where('type', FinancialTransaction::TYPE_OUTFLOW)->sum('amount'), 2);

                return [
                    'date' => $date,
                    'inflow' => $inflow,
                    'outflow' => $outflow,
                    'net' => round($inflow - $outflow, 2),
                ];
            })
            ->values();

        $byUnit = $transactions
            ->groupBy('unit_id')
            ->map(function ($unitTxs, $uid) {
                $unitName = $unitTxs->first()?->unit?->name ?? "Unidade #{$uid}";
                $inflow = round($unitTxs->where('type', FinancialTransaction::TYPE_INFLOW)->sum('amount'), 2);
                $outflow = round($unitTxs->where('type', FinancialTransaction::TYPE_OUTFLOW)->sum('amount'), 2);

                return [
                    'unit_id' => (int) $uid,
                    'unit_name' => $unitName,
                    'inflow' => $inflow,
                    'outflow' => $outflow,
                    'net' => round($inflow - $outflow, 2),
                ];
            })
            ->values();

        $byPaymentMethod = $transactions
            ->where('type', FinancialTransaction::TYPE_INFLOW)
            ->groupBy('payment_method_id')
            ->map(function ($methodTxs) {
                $method = $methodTxs->first()?->paymentMethod;

                return [
                    'payment_method_id' => $method?->id,
                    'payment_method_name' => $method?->name ?? 'Não informado',
                    'count' => $methodTxs->count(),
                    'gross_amount' => round($methodTxs->sum('amount'), 2),
                    'fee_amount' => round($methodTxs->sum('fee_amount'), 2),
                    'net_amount' => round($methodTxs->sum('net_amount'), 2),
                ];
            })
            ->values();

        return [
            'period' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'unit_id' => $unitId,
            ],
            'totals' => [
                'total_inflow' => $totalInflow,
                'total_inflow_net' => $totalInflowNet,
                'total_fees' => $totalFees,
                'total_outflow' => $totalOutflow,
                'net_cash_flow' => round($totalInflow - $totalOutflow, 2),
                'pending_receivable' => $pendingReceivable,
                'overdue_receivable' => $overdueReceivable,
                'pending_payable' => $pendingPayable,
                'overdue_payable' => $overduePayable,
            ],
            'cash_flow_by_day' => $cashFlowByDay,
            'by_unit' => $byUnit,
            'by_payment_method' => $byPaymentMethod,
        ];
    }

    private function resolveOpenStatus(string $dueDate): string
    {
        return $dueDate < now()->format('Y-m-d')
            ? FinancialAccount::STATUS_OVERDUE
            : FinancialAccount::STATUS_PENDING;
    }

    private function recalculateStatus(FinancialAccount $account): string
    {
        if ($account->status === FinancialAccount::STATUS_CANCELLED) {
            return FinancialAccount::STATUS_CANCELLED;
        }

        if ($account->remainingAmount() <= 0.001) {
            return FinancialAccount::STATUS_PAID;
        }

        if ((float) $account->paid_amount > 0) {
            return FinancialAccount::STATUS_PARTIAL;
        }

        return $this->resolveOpenStatus($account->due_date->format('Y-m-d'));
    }
}
