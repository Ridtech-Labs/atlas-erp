<?php

declare(strict_types=1);

namespace App\Core\Administration\Filament\Resources\Expenses;

use App\Administration\Services\AdministrationAccessService;
use App\Finance\Models\ExpenseCategory;
use App\Fleet\Models\FleetAsset;
use App\Operations\Models\Job;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ExpenseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Expense details')->schema([
                DatePicker::make('expense_date')->required()->native(false),
                Select::make('expense_category_id')->label('Category')->options(fn (): array => self::categories())->searchable()->required(),
                TextInput::make('description')->required()->maxLength(65535)->columnSpanFull(),
                TextInput::make('amount')->numeric()->minValue(0.01)->required(),
                TextInput::make('currency')->required()->maxLength(3)->default(fn (): string => self::currency()),
                TextInput::make('recipient_name')->label('Recipient or supplier')->maxLength(255)->columnSpanFull(),
            ])->columns(['default' => 1, 'md' => 2]),
            Section::make('Additional information')->schema([
                Select::make('job_id')->label('Related Job')->options(fn (): array => self::jobs())->searchable(),
                Select::make('fleet_asset_id')->label('Related Fleet Asset')->options(fn (): array => self::fleetAssets())->searchable(),
                Textarea::make('notes')->rows(3)->columnSpanFull(),
            ])->columns(['default' => 1, 'md' => 2])->collapsible()->collapsed(),
        ]);
    }

    /** @return array<int, string> */
    private static function categories(): array
    {
        $companyId = self::companyId();

        return $companyId === null ? [] : ExpenseCategory::query()->where('company_id', $companyId)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<int, string> */
    private static function jobs(): array
    {
        $companyId = self::companyId();

        return $companyId === null ? [] : Job::query()->where('company_id', $companyId)->latest('id')->pluck('job_number', 'id')->all();
    }

    /** @return array<int, string> */
    private static function fleetAssets(): array
    {
        $companyId = self::companyId();

        return $companyId === null ? [] : FleetAsset::query()->where('company_id', $companyId)->orderBy('asset_number')->pluck('asset_number', 'id')->all();
    }

    private static function currency(): string
    {
        $user = auth()->user();
        $company = $user ? app(AdministrationAccessService::class)->activeCompany($user) : null;

        return is_string($company?->currency) ? $company->currency : 'GHS';
    }

    private static function companyId(): ?int
    {
        $user = auth()->user();

        return $user ? app(AdministrationAccessService::class)->activeCompanyId($user) : null;
    }
}
