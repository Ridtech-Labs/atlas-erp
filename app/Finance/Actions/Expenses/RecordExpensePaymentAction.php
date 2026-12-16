<?php

declare(strict_types=1);

namespace App\Finance\Actions\Expenses;

use App\Administration\Enums\PermissionName;
use App\Administration\Services\AdministrationAccessService;
use App\Administration\Services\AdministrationActivityLogger;
use App\Core\Shared\Exceptions\BusinessException;
use App\Finance\Actions\Expenses\Concerns\AuthorizesExpense;
use App\Finance\Enums\ExpenseStatus;
use App\Finance\Models\Expense;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RecordExpensePaymentAction
{
    use AuthorizesExpense;

    public function __construct(
        private readonly AdministrationAccessService $access,
        private readonly AdministrationActivityLogger $logger,
    ) {}

    /** @param array<string, mixed> $data */
    public function execute(Expense $expense, array $data, User $actor): Expense
    {
        $this->authorizeExpense($actor, $expense, PermissionName::ExpensesRecordPayment, $this->access);

        return DB::transaction(function () use ($expense, $data, $actor): Expense {
            $locked = Expense::query()->whereKey($expense->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== ExpenseStatus::Unpaid) {
                throw new BusinessException('Only unpaid expenses can be settled.', 422);
            }

            $payment = ExpenseData::payment($data, $locked->expense_date->toDateString());
            $locked->forceFill([
                ...$payment,
                'status' => ExpenseStatus::Paid->value,
                'paid_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ])->save();

            $this->logger->log('expense.paid', 'Expense payment recorded', $actor, $locked, [
                'tenant_id' => $locked->tenant_id,
                'company_id' => $locked->company_id,
                'expense_number' => $locked->expense_number,
                'payment_method' => $locked->payment_method,
                'payment_reference' => $locked->payment_reference,
            ]);

            return $locked->refresh();
        });
    }
}
