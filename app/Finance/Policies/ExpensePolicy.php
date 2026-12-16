<?php

declare(strict_types=1);

namespace App\Finance\Policies;

use App\Administration\Enums\PermissionName;
use App\Administration\Services\AdministrationAccessService;
use App\Finance\Enums\ExpenseStatus;
use App\Finance\Models\Expense;
use App\Models\User;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

class ExpensePolicy
{
    public function __construct(
        private readonly AdministrationAccessService $access,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->has($user, PermissionName::ExpensesView) && $this->access->hasActiveCompanyContext($user);
    }

    public function view(User $user, Expense $expense): bool
    {
        return $this->has($user, PermissionName::ExpensesView) && $this->inActiveCompany($user, $expense);
    }

    public function create(User $user): bool
    {
        return $this->has($user, PermissionName::ExpensesCreate) && $this->access->hasActiveCompanyContext($user);
    }

    public function update(User $user, Expense $expense): bool
    {
        return $this->has($user, PermissionName::ExpensesUpdate) && $expense->status === ExpenseStatus::Unpaid && $this->inActiveCompany($user, $expense);
    }

    public function recordPayment(User $user, Expense $expense): bool
    {
        return $this->has($user, PermissionName::ExpensesRecordPayment) && $expense->status === ExpenseStatus::Unpaid && $this->inActiveCompany($user, $expense);
    }

    public function addEvidence(User $user, Expense $expense): bool
    {
        return $this->has($user, PermissionName::ExpensesManageEvidence) && $this->inActiveCompany($user, $expense);
    }

    public function void(User $user, Expense $expense): bool
    {
        return $this->has($user, PermissionName::ExpensesVoid) && $expense->status === ExpenseStatus::Unpaid && $this->inActiveCompany($user, $expense);
    }

    public function reverse(User $user, Expense $expense): bool
    {
        return $this->has($user, PermissionName::ExpensesReverse) && $expense->status === ExpenseStatus::Paid && $this->inActiveCompany($user, $expense);
    }

    public function delete(User $user, Expense $expense): bool
    {
        return false;
    }

    private function inActiveCompany(User $user, Expense $expense): bool
    {
        return $this->access->canAccessActiveOperationalCompany($user, $expense->company_id, $expense->tenant_id);
    }

    private function has(User $user, PermissionName $permission): bool
    {
        try {
            return $user->hasPermissionTo($permission->value);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }
}
