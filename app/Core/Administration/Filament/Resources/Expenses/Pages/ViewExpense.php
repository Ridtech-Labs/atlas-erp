<?php

declare(strict_types=1);

namespace App\Core\Administration\Filament\Resources\Expenses\Pages;

use App\Core\Administration\Filament\Resources\Expenses\ExpenseResource;
use App\Core\Shared\Exceptions\BusinessException;
use App\Finance\Actions\Expenses\AddExpenseEvidenceAction;
use App\Finance\Actions\Expenses\RecordExpensePaymentAction;
use App\Finance\Actions\Expenses\ReverseExpenseAction;
use App\Finance\Actions\Expenses\VoidExpenseAction;
use App\Finance\Models\Expense;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewExpense extends ViewRecord
{
    protected static string $resource = ExpenseResource::class;

    public function getTitle(): string
    {
        return $this->expense()->expense_number;
    }

    public function getSubheading(): ?string
    {
        return 'Company-scoped operational expenditure with a protected evidence trail.';
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->visible(fn (): bool => (bool) $this->authenticatedUser()->can('update', $this->expense())),
            Action::make('recordPayment')->label('Record Payment')->form([
                DatePicker::make('paid_at')->label('Payment date')->required()->native(false),
                Select::make('payment_method')->options(['Cash' => 'Cash', 'Bank transfer' => 'Bank transfer', 'Mobile money' => 'Mobile money', 'Card' => 'Card', 'Cheque' => 'Cheque', 'Other' => 'Other'])->searchable()->required(),
                TextInput::make('payment_reference')->label('Payment reference')->maxLength(255)->helperText('Optional for cash payments.'),
            ])->action(fn (array $data) => $this->run(fn () => app(RecordExpensePaymentAction::class)->execute($this->expense(), $data, $this->authenticatedUser()), 'Payment recorded'))
                ->visible(fn (): bool => (bool) $this->authenticatedUser()->can('recordPayment', $this->expense())),
            Action::make('addEvidence')->label('Add supporting evidence')->form([
                FileUpload::make('attachments')->label('Receipt or supporting evidence')->multiple()->disk('local')->directory('expense-receipts')->preserveFilenames()->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->maxSize(10240)->required(),
            ])->action(fn (array $data) => $this->run(fn () => app(AddExpenseEvidenceAction::class)->execute($this->expense(), $this->paths($data['attachments'] ?? []), $this->authenticatedUser()), 'Supporting evidence added'))
                ->visible(fn (): bool => (bool) $this->authenticatedUser()->can('addEvidence', $this->expense())),
            Action::make('void')->label('Void Expense')->color('danger')->requiresConfirmation()->form([Textarea::make('reason')->label('Void reason')->required()->rows(3)])->action(fn (array $data) => $this->run(fn () => app(VoidExpenseAction::class)->execute($this->expense(), $data['reason'] ?? null, $this->authenticatedUser()), 'Expense voided'))
                ->visible(fn (): bool => (bool) $this->authenticatedUser()->can('void', $this->expense())),
            Action::make('reverse')->label('Reverse Expense')->color('danger')->requiresConfirmation()->form([Textarea::make('reason')->label('Reversal reason')->required()->rows(3)->helperText('A reversal corrects the recorded payment; it does not record a refund.')])->action(fn (array $data) => $this->run(fn () => app(ReverseExpenseAction::class)->execute($this->expense(), $data['reason'] ?? null, $this->authenticatedUser()), 'Expense reversed'))
                ->visible(fn (): bool => (bool) $this->authenticatedUser()->can('reverse', $this->expense())),
            Action::make('viewEvidence')->label('View evidence')->url(fn (): ?string => $this->evidenceUrl())->openUrlInNewTab()->visible(fn (): bool => $this->expense()->getMedia('expense-receipts')->isNotEmpty()),
            Action::make('downloadEvidence')->label('Download evidence')->url(fn (): ?string => $this->evidenceUrl(true))->visible(fn (): bool => $this->expense()->getMedia('expense-receipts')->isNotEmpty()),
        ];
    }

    private function run(\Closure $operation, string $message): void
    {
        try {
            $operation();
            Notification::make()->success()->title($message)->send();
            $this->redirect(ExpenseResource::getUrl('view', ['record' => $this->expense()]));
        } catch (BusinessException $exception) {
            Notification::make()->danger()->title('Expense could not be updated')->body($exception->getMessage())->send();
        }
    }

    private function expense(): Expense
    {
        if (! $this->record instanceof Expense) {
            throw new \RuntimeException('Expected Expense.');
        }

        return $this->record;
    }

    private function authenticatedUser(): User
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }

    /** @return list<string> */
    private function paths(mixed $paths): array
    {
        return is_array($paths) ? array_values(array_filter($paths, static fn (mixed $path): bool => is_string($path) && $path !== '')) : [];
    }

    private function evidenceUrl(bool $download = false): ?string
    {
        $media = $this->expense()->getFirstMedia('expense-receipts');

        return $media === null ? null : route('atlas.expenses.evidence.show', ['expense' => $this->expense(), 'media' => $media, 'download' => $download ? 1 : null]);
    }
}
