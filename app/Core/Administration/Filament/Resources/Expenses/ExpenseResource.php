<?php

declare(strict_types=1);

namespace App\Core\Administration\Filament\Resources\Expenses;

use App\Administration\Services\AdministrationAccessService;
use App\Core\Administration\Filament\Resources\Expenses\Pages\EditExpense;
use App\Core\Administration\Filament\Resources\Expenses\Pages\ViewExpense;
use App\Finance\Models\Expense;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ExpenseResource extends Resource
{
    protected static ?string $model = Expense::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $recordTitleAttribute = 'expense_number';

    public static function form(Schema $schema): Schema
    {
        return ExpenseForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ExpenseInfolist::configure($schema);
    }

    public static function getPages(): array
    {
        return ['view' => ViewExpense::route('/{record}'), 'edit' => EditExpense::route('/{record}/edit')];
    }

    public static function getEloquentQuery(): Builder
    {
        $companyId = ($user = auth()->user()) ? app(AdministrationAccessService::class)->activeCompanyId($user) : null;

        return is_int($companyId) ? parent::getEloquentQuery()->with(['category', 'job', 'fleetAsset', 'creator'])->where('company_id', $companyId) : parent::getEloquentQuery()->whereRaw('1 = 0');
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return static::getEloquentQuery();
    }
}
