<?php

declare(strict_types=1);

namespace App\Core\Administration\Filament\Resources\ExpenseCategories\Pages;

use App\Core\Administration\Filament\Resources\ExpenseCategories\ExpenseCategoryResource;
use App\Core\Shared\Exceptions\BusinessException;
use App\Finance\Models\ExpenseCategory;
use App\Models\User;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EditExpenseCategory extends EditRecord
{
    protected static string $resource = ExpenseCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof ExpenseCategory) {
            throw new \RuntimeException('Expected Expense Category.');
        }
        $name = Str::squish((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new BusinessException('Enter an expense category name.', 422);
        }

        return DB::transaction(function () use ($record, $data, $name): ExpenseCategory {
            if (ExpenseCategory::query()->where('company_id', $record->company_id)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->whereKeyNot($record->getKey())->exists()) {
                throw new BusinessException('An expense category with this name already exists for the active company.', 422);
            }
            $record->fill(['name' => $name, 'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null, 'is_active' => (bool) ($data['is_active'] ?? false), 'updated_by' => $this->actor()->getKey()])->save();

            return $record->refresh();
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
