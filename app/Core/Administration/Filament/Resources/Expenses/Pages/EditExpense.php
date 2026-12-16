<?php

declare(strict_types=1);

namespace App\Core\Administration\Filament\Resources\Expenses\Pages;

use App\Core\Administration\Filament\Resources\Expenses\ExpenseResource;
use App\Finance\Actions\Expenses\UpdateUnpaidExpenseAction;
use App\Finance\Enums\ExpenseStatus;
use App\Finance\Models\Expense;
use App\Models\User;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditExpense extends EditRecord
{
    protected static string $resource = ExpenseResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        if ((string) $this->expense()->getRawOriginal('status') !== ExpenseStatus::Unpaid->value) {
            $this->redirect(ExpenseResource::getUrl('view', ['record' => $this->expense()]));
        }
    }

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof Expense) {
            throw new \RuntimeException('Expected Expense.');
        }

        return app(UpdateUnpaidExpenseAction::class)->execute($record, $data, $this->actor());
    }

    private function expense(): Expense
    {
        if (! $this->record instanceof Expense) {
            throw new \RuntimeException('Expected Expense.');
        }

        return $this->record;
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
