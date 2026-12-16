<?php

declare(strict_types=1);

namespace App\Finance\Actions\Expenses;

use App\Administration\Enums\PermissionName;
use App\Administration\Services\AdministrationAccessService;
use App\Administration\Services\AdministrationActivityLogger;
use App\Core\Shared\Exceptions\BusinessException;
use App\Core\Tenancy\Models\Company;
use App\Finance\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProvisionDefaultExpenseCategoriesAction
{
    /** @var list<string> */
    public const DEFAULT_CATEGORIES = [
        'Food & refreshments',
        'Transport & travelling (T&T)',
        'Maintenance & repairs',
        'Fuel & lubricants',
        'Staff welfare',
        'Office expenses',
        'Insurance',
        'Utilities',
        'Operational supplies',
        'Other expenses',
    ];

    public function __construct(
        private readonly AdministrationAccessService $access,
        private readonly AdministrationActivityLogger $logger,
    ) {}

    public function execute(User $actor): int
    {
        if (! $actor->hasPermissionTo(PermissionName::ExpenseCategoriesManage->value)) {
            throw new BusinessException('You are not allowed to manage expense categories.', 403);
        }

        $company = $this->access->activeCompany($actor);
        if (! $company instanceof Company || ! $this->access->canAccessActiveOperationalCompany($actor, $company->getKey(), $company->tenant_id)) {
            throw new BusinessException('Select an authorized company before managing expense categories.', 403);
        }

        return DB::transaction(function () use ($company, $actor): int {
            $created = 0;
            foreach (self::DEFAULT_CATEGORIES as $name) {
                $category = ExpenseCategory::query()->firstOrCreate([
                    'tenant_id' => $company->tenant_id,
                    'company_id' => $company->getKey(),
                    'name' => $name,
                ], [
                    'is_active' => true,
                    'created_by' => $actor->getKey(),
                    'updated_by' => $actor->getKey(),
                ]);
                $created += $category->wasRecentlyCreated ? 1 : 0;
            }

            $this->logger->log('expense_categories.provisioned', 'Default expense categories provisioned', $actor, $company, [
                'tenant_id' => $company->tenant_id,
                'company_id' => $company->getKey(),
                'created_count' => $created,
            ]);

            return $created;
        });
    }
}
