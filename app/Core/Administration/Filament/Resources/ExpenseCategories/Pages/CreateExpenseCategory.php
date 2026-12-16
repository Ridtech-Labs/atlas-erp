<?php

declare(strict_types=1);

namespace App\Core\Administration\Filament\Resources\ExpenseCategories\Pages;

use App\Administration\Services\AdministrationAccessService;
use App\Core\Administration\Filament\Resources\ExpenseCategories\ExpenseCategoryResource;
use App\Core\Shared\Exceptions\BusinessException;
use App\Core\Tenancy\Models\Company;
use App\Finance\Models\ExpenseCategory;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateExpenseCategory extends CreateRecord
{
    protected static string $resource = ExpenseCategoryResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = $this->actor();
        $access = app(AdministrationAccessService::class);
        $company = $access->activeCompany($actor);
        abort_unless($company instanceof Company && $access->canAccessActiveOperationalCompany($actor, $company->getKey(), $company->tenant_id), 403);

        $name = Str::squish((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new BusinessException('Enter an expense category name.', 422);
        }

        return DB::transaction(function () use ($company, $actor, $data, $name): ExpenseCategory {
            if (ExpenseCategory::query()->where('company_id', $company->getKey())->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
                throw new BusinessException('An expense category with this name already exists for the active company.', 422);
            }

            return ExpenseCategory::query()->create([
                'tenant_id' => $company->tenant_id, 'company_id' => $company->getKey(), 'name' => $name,
                'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
                'is_active' => (bool) ($data['is_active'] ?? true), 'created_by' => $actor->getKey(), 'updated_by' => $actor->getKey(),
            ]);
        });
    }

    private function actor(): User
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
