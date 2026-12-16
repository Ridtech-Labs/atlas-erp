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

class ReverseExpenseAction
{
    use AuthorizesExpense;

    public function __construct(
        private readonly AdministrationAccessService $access,
        private readonly AdministrationActivityLogger $logger,
    ) {}

    public function execute(Expense $expense, mixed $reason, User $actor): Expense
    {
        $this->authorizeExpense($actor, $expense, PermissionName::ExpensesReverse, $this->access);

        return DB::transaction(function () use ($expense, $reason, $actor): Expense {
            $locked = Expense::query()->whereKey($expense->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== ExpenseStatus::Paid) {
                throw new BusinessException('Only paid expenses can be reversed.', 422);
            }

            $locked->forceFill([
                'status' => ExpenseStatus::Reversed->value,
                'reversal_reason' => ExpenseData::reason($reason, 'Enter a reason for reversing this expense.'),
                'reversed_at' => now(),
                'reversed_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ])->save();

            $this->logger->log('expense.reversed', 'Paid expense reversed', $actor, $locked, ['tenant_id' => $locked->tenant_id, 'company_id' => $locked->company_id, 'expense_number' => $locked->expense_number, 'reason' => $locked->reversal_reason]);

            return $locked->refresh();
        });
    }
}
