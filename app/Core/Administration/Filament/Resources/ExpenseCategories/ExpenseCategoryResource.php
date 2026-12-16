<?php

declare(strict_types=1);

namespace App\Core\Administration\Filament\Resources\ExpenseCategories;

use App\Administration\Services\AdministrationAccessService;
use App\Core\Administration\Filament\Resources\ExpenseCategories\Pages\CreateExpenseCategory;
use App\Core\Administration\Filament\Resources\ExpenseCategories\Pages\EditExpenseCategory;
use App\Core\Administration\Filament\Resources\ExpenseCategories\Pages\ListExpenseCategories;
use App\Finance\Models\ExpenseCategory;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ExpenseCategoryResource extends Resource
{
    protected static ?string $model = ExpenseCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Expense Categories';

    protected static ?int $navigationSort = 45;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Expense category')->schema([
                TextInput::make('name')->required()->maxLength(160),
                Toggle::make('is_active')->label('Available for new expenses')->default(true),
                Textarea::make('description')->rows(3)->columnSpanFull(),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('description')->limit(60)->placeholder('—'),
            IconColumn::make('is_active')->label('Active')->boolean(),
            TextColumn::make('updated_at')->label('Updated')->since()->sortable(),
        ])->defaultSort('name')->emptyStateHeading('No expense categories yet')->emptyStateDescription('Provision the standard categories or create one for the active company.');
    }

    public static function getPages(): array
    {
        return ['index' => ListExpenseCategories::route('/'), 'create' => CreateExpenseCategory::route('/create'), 'edit' => EditExpenseCategory::route('/{record}/edit')];
    }

    public static function getEloquentQuery(): Builder
    {
        $companyId = ($user = auth()->user()) ? app(AdministrationAccessService::class)->activeCompanyId($user) : null;

        return is_int($companyId) ? parent::getEloquentQuery()->where('company_id', $companyId) : parent::getEloquentQuery()->whereRaw('1 = 0');
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return static::getEloquentQuery();
    }
}
