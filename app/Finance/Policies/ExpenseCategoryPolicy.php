<?php

declare(strict_types=1);

namespace App\Finance\Policies;

use App\Administration\Enums\PermissionName;
use App\Administration\Services\AdministrationAccessService;
use App\Finance\Models\ExpenseCategory;
use App\Models\User;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

class ExpenseCategoryPolicy
{
    public function __construct(
        private readonly AdministrationAccessService $access,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->allowed($user) && $this->access->hasActiveCompanyContext($user);
    }

    public function view(User $user, ExpenseCategory $category): bool
    {
        return $this->allowed($user) && $this->access->canAccessActiveOperationalCompany($user, $category->company_id, $category->tenant_id);
    }

    public function create(User $user): bool
    {
        return $this->allowed($user) && $this->access->hasActiveCompanyContext($user);
    }

    public function update(User $user, ExpenseCategory $category): bool
    {
        return $this->view($user, $category);
    }

    public function delete(User $user, ExpenseCategory $category): bool
    {
        return false;
    }

    private function allowed(User $user): bool
    {
        try {
            return $user->hasPermissionTo(PermissionName::ExpenseCategoriesManage->value);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }
}
