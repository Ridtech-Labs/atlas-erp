<?php

declare(strict_types=1);

namespace App\Core\Administration\Filament\Resources\Expenses;

use App\Finance\Enums\ExpenseStatus;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ExpenseInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Expense')->schema([
                TextEntry::make('expense_number')->label('Reference'), TextEntry::make('status')->badge()->formatStateUsing(fn (ExpenseStatus $state): string => $state->label())->color(fn (ExpenseStatus $state): string => match ($state) {
                    ExpenseStatus::Paid => 'success', ExpenseStatus::Unpaid => 'warning', ExpenseStatus::Voided, ExpenseStatus::Reversed => 'gray',
                }),
                TextEntry::make('expense_date')->date(), TextEntry::make('category.name')->label('Category'),
                TextEntry::make('description')->columnSpanFull(), TextEntry::make('amount')->money(fn ($record): string => $record->currency),
                TextEntry::make('recipient_name')->label('Recipient or supplier')->placeholder('Not recorded'), TextEntry::make('job.job_number')->label('Related Job')->placeholder('Not linked'),
                TextEntry::make('fleetAsset.asset_number')->label('Related Fleet Asset')->placeholder('Not linked'), TextEntry::make('paid_at')->label('Payment date')->date()->placeholder('Not paid'),
                TextEntry::make('payment_method')->placeholder('Not recorded'), TextEntry::make('payment_reference')->placeholder('Not recorded'),
                TextEntry::make('void_reason')->visible(fn ($record): bool => $record->status === ExpenseStatus::Voided)->columnSpanFull(),
                TextEntry::make('reversal_reason')->visible(fn ($record): bool => $record->status === ExpenseStatus::Reversed)->columnSpanFull(),
                TextEntry::make('notes')->placeholder('No notes')->columnSpanFull(),
            ])->columns(2),
        ]);
    }
}
