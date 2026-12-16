<?php

declare(strict_types=1);

namespace App\Core\Administration\Filament\Resources\ExpenseCategories\Pages;

use App\Core\Administration\Filament\Resources\ExpenseCategories\ExpenseCategoryResource;
use App\Finance\Actions\Expenses\ProvisionDefaultExpenseCategoriesAction;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListExpenseCategories extends ListRecords
{
    protected static string $resource = ExpenseCategoryResource::class;

    protected ?string $subheading = 'Configure categories for the active company. Categories used by historical expenses are retained and can be made inactive for future use.';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('provisionDefaults')
                ->label('Provision default categories')
                ->requiresConfirmation()
                ->action(function (): void {
                    $count = app(ProvisionDefaultExpenseCategoriesAction::class)->execute($this->authenticatedUser());
                    Notification::make()->success()->title('Default categories provisioned')->body($count === 0 ? 'All standard categories already exist.' : sprintf('%d standard categories added.', $count))->send();
                }),
            CreateAction::make()->label('New expense category')->extraAttributes(['class' => 'atlas-primary-action']),
        ];
    }

    private function authenticatedUser(): User
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
