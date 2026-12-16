<?php

declare(strict_types=1);

namespace App\Finance\Actions\Expenses;

use App\Administration\Enums\PermissionName;
use App\Administration\Services\AdministrationAccessService;
use App\Administration\Services\AdministrationActivityLogger;
use App\Core\Shared\Exceptions\BusinessException;
use App\Core\Shared\Services\TenantSequenceService;
use App\Finance\Actions\Expenses\Concerns\AuthorizesExpense;
use App\Finance\Enums\ExpenseStatus;
use App\Finance\Models\Expense;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateExpenseAction
{
    use AuthorizesExpense;

    public function __construct(
        private readonly AdministrationAccessService $access,
        private readonly AdministrationActivityLogger $logger,
        private readonly TenantSequenceService $sequences,
        private readonly AddExpenseEvidenceAction $evidence,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $attachmentPaths
     */
    public function execute(array $data, User $actor, array $attachmentPaths = []): Expense
    {
        $company = $this->activeCompany($actor, PermissionName::ExpensesCreate, $this->access);
        $attributes = ExpenseData::attributes($data, $company->tenant_id, $company->getKey());
        $isPaid = (bool) ($data['record_as_paid'] ?? false);

        if ($isPaid && ! $actor->hasPermissionTo(PermissionName::ExpensesRecordPayment->value)) {
            throw new BusinessException('You are not allowed to record expense payments.', 403);
        }

        $payment = $isPaid ? ExpenseData::payment($data, $attributes['expense_date']) : null;

        return DB::transaction(function () use ($company, $attributes, $isPaid, $payment, $actor, $attachmentPaths): Expense {
            $sequence = $this->sequences->nextValue($company->tenant_id, 'expense');
            $expense = Expense::query()->create([
                ...$attributes,
                'tenant_id' => $company->tenant_id,
                'company_id' => $company->getKey(),
                'expense_number' => sprintf('EXP-%05d', $sequence),
                'status' => $isPaid ? ExpenseStatus::Paid->value : ExpenseStatus::Unpaid->value,
                ...($payment ?? []),
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
                'paid_by' => $isPaid ? $actor->getKey() : null,
            ]);

            $this->evidence->attach($expense, $attachmentPaths, $actor, false);

            $this->logger->log('expense.created', 'Expense recorded', $actor, $expense, [
                'tenant_id' => $expense->tenant_id,
                'company_id' => $expense->company_id,
                'expense_number' => $expense->expense_number,
                'amount' => $expense->amount,
                'currency' => $expense->currency,
                'status' => $isPaid ? ExpenseStatus::Paid->value : ExpenseStatus::Unpaid->value,
            ]);

            return $expense->refresh();
        });
    }
}
