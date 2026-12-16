<?php

declare(strict_types=1);

namespace App\Finance\Actions\Expenses\Concerns;

use App\Administration\Enums\PermissionName;
use App\Administration\Services\AdministrationAccessService;
use App\Core\Shared\Exceptions\BusinessException;
use App\Core\Tenancy\Models\Company;
use App\Finance\Models\Expense;
use App\Models\User;

trait AuthorizesExpense
{
    private function activeCompany(User $actor, PermissionName $permission, AdministrationAccessService $access): Company
    {
        if (! $actor->hasPermissionTo($permission->value)) {
            throw new BusinessException('You are not allowed to manage expenses.', 403);
        }

        $company = $access->activeCompany($actor);
        if (! $company instanceof Company || ! $access->canAccessActiveOperationalCompany($actor, $company->getKey(), $company->tenant_id)) {
            throw new BusinessException('Select an authorized company before managing expenses.', 403);
        }

        return $company;
    }

    private function authorizeExpense(User $actor, Expense $expense, PermissionName $permission, AdministrationAccessService $access): void
    {
        if (! $actor->hasPermissionTo($permission->value)
            || ! $access->canAccessActiveOperationalCompany($actor, $expense->company_id, $expense->tenant_id)) {
            throw new BusinessException('You are not allowed to manage this expense.', 403);
        }
    }
}
