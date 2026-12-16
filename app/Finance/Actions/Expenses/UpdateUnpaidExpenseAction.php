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

class UpdateUnpaidExpenseAction
{
    use AuthorizesExpense;

    public function __construct(
        private readonly AdministrationAccessService $access,
        private readonly AdministrationActivityLogger $logger,
    ) {}

    /** @param array<string, mixed> $data */
    public function execute(Expense $expense, array $data, User $actor): Expense
    {
        $this->authorizeExpense($actor, $expense, PermissionName::ExpensesUpdate, $this->access);

        return DB::transaction(function () use ($expense, $data, $actor): Expense {
            $locked = Expense::query()->whereKey($expense->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== ExpenseStatus::Unpaid) {
                throw new BusinessException('Only unpaid expenses can be edited. Paid, voided, and reversed expenses retain their original financial details.', 422);
            }

            $attributes = ExpenseData::attributes($data, $locked->tenant_id, $locked->company_id);
            $locked->fill([...$attributes, 'updated_by' => $actor->getKey()])->save();

            $this->logger->log('expense.updated', 'Unpaid expense updated', $actor, $locked, [
                'tenant_id' => $locked->tenant_id,
                'company_id' => $locked->company_id,
                'expense_number' => $locked->expense_number,
            ]);

            return $locked->refresh();
        });
    }
}
