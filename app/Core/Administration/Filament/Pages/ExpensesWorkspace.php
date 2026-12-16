<?php

declare(strict_types=1);

namespace App\Core\Administration\Filament\Pages;

use App\Administration\Enums\PermissionName;
use App\Administration\Services\AdministrationAccessService;
use App\Core\Administration\Filament\Resources\Expenses\ExpenseResource;
use App\Core\Shared\Exceptions\BusinessException;
use App\Core\Tenancy\Models\Company;
use App\Finance\Actions\Expenses\CreateExpenseAction;
use App\Finance\Enums\ExpenseStatus;
use App\Finance\Models\Expense;
use App\Finance\Models\ExpenseCategory;
use App\Fleet\Models\FleetAsset;
use App\Models\User;
use App\Operations\Models\Job;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use UnitEnum;

class ExpensesWorkspace extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Expenses';

    protected static ?int $navigationSort = 21;

    protected static ?string $title = 'Expenses';

    protected static ?string $slug = 'expenses';

    protected string $view = 'filament.pages.expenses-workspace';

    public string $tab = 'all';

    /** @var array{search:string,status:string,category_id:string,currency:string,payment_method:string,job_id:string,fleet_asset_id:string,evidence:string,from:string,until:string} */
    public array $filters = ['search' => '', 'status' => '', 'category_id' => '', 'currency' => '', 'payment_method' => '', 'job_id' => '', 'fleet_asset_id' => '', 'evidence' => '', 'from' => '', 'until' => ''];

    public function getSubheading(): ?string
    {
        return 'Register, settle, and review company operational expenditure with an auditable private evidence trail.';
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }
        try {
            return $user->hasPermissionTo(PermissionName::ExpensesView->value) && app(AdministrationAccessService::class)->hasActiveCompanyContext($user);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }

    public function canCreateExpenses(): bool
    {
        try {
            return $this->actor()->hasPermissionTo(PermissionName::ExpensesCreate->value);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }

    /** @return Collection<int, Expense> */
    public function records(): Collection
    {
        [$tenantId, $companyId] = $this->context();
        $query = Expense::query()->with(['category', 'job', 'fleetAsset', 'creator'])->where('tenant_id', $tenantId)->where('company_id', $companyId);
        $this->applyFilters($query);

        if ($this->tab === 'unpaid') {
            $query->where('status', ExpenseStatus::Unpaid->value);
        }
        if ($this->tab === 'paid') {
            $query->where('status', ExpenseStatus::Paid->value);
        }
        if ($this->tab === 'history') {
            $query->whereIn('status', [ExpenseStatus::Voided->value, ExpenseStatus::Reversed->value]);
        }

        return $query->latest('expense_date')->latest('id')->limit(100)->get();
    }

    /** @return array{total:array{count:int,amounts:array<string,float>},paid:array{count:int,amounts:array<string,float>},unpaid:array{count:int,amounts:array<string,float>},this_month:array{count:int,amounts:array<string,float>}} */
    public function summary(): array
    {
        [$tenantId, $companyId] = $this->context();
        $base = Expense::query()->where('tenant_id', $tenantId)->where('company_id', $companyId)->whereIn('status', [ExpenseStatus::Unpaid->value, ExpenseStatus::Paid->value]);

        return [
            'total' => $this->amountSummary(clone $base),
            'paid' => $this->amountSummary((clone $base)->where('status', ExpenseStatus::Paid->value)),
            'unpaid' => $this->amountSummary((clone $base)->where('status', ExpenseStatus::Unpaid->value)),
            'this_month' => $this->amountSummary((clone $base)->whereBetween('expense_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])),
        ];
    }

    /** @return Collection<int, ExpenseCategory> */
    public function categories(): Collection
    {
        [, $companyId] = $this->context();

        return ExpenseCategory::query()->where('company_id', $companyId)->orderBy('name')->get();
    }

    public function updatedTab(): void
    {
        $this->filters['status'] = '';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('addExpense')
                ->label('Add Expense')->icon('heroicon-o-plus')->button()->extraAttributes(['class' => 'atlas-primary-action'])
                ->visible(fn (): bool => $this->canCreateExpenses())
                ->modalHeading('Add expense')->modalDescription('Record company expenditure. You can register it as paid now or settle an unpaid expense later.')
                ->modalSubmitAction(fn (Action $action): Action => $action
                    ->label('Save expense')
                    ->extraAttributes(['class' => 'atlas-primary-action']))
                ->form($this->expenseForm())
                ->action(fn (array $data): mixed => $this->createExpense($data)),
        ];
    }

    /** @return array<int, mixed> */
    private function expenseForm(): array
    {
        return [
            Section::make('Expense details')->schema([
                DatePicker::make('expense_date')->label('Expense date')->default(now())->required()->native(false),
                Select::make('expense_category_id')->label('Category')->options(fn (): array => $this->activeCategories())->searchable()->required(),
                TextInput::make('description')->required()->maxLength(65535)->columnSpanFull(),
                TextInput::make('amount')->numeric()->minValue(0.01)->required(),
                TextInput::make('currency')->required()->maxLength(3)->default(fn (): string => $this->companyCurrency()),
                TextInput::make('recipient_name')->label('Recipient or supplier')->maxLength(255)->columnSpanFull(),
            ])->columns(['default' => 1, 'md' => 2]),
            Toggle::make('record_as_paid')->label('Record as paid')->live(),
            Section::make('Payment details')->schema([
                DatePicker::make('paid_at')->label('Payment date')->required()->native(false),
                Select::make('payment_method')->options(['Cash' => 'Cash', 'Bank transfer' => 'Bank transfer', 'Mobile money' => 'Mobile money', 'Card' => 'Card', 'Cheque' => 'Cheque', 'Other' => 'Other'])->required(),
                TextInput::make('payment_reference')->label('Payment reference')->maxLength(255)->helperText('Optional for cash payments.')->columnSpanFull(),
            ])->columns(['default' => 1, 'md' => 2])->visible(fn (Get $get): bool => (bool) $get('record_as_paid')),
            Section::make('Additional information')->schema([
                Select::make('job_id')->label('Related Job')->options(fn (): array => $this->jobs())->searchable(),
                Select::make('fleet_asset_id')->label('Related Fleet Asset')->options(fn (): array => $this->fleetAssets())->searchable(),
                Textarea::make('notes')->rows(3)->columnSpanFull(),
            ])->columns(['default' => 1, 'md' => 2])->collapsible()->collapsed(),
            FileUpload::make('attachments')->label('Receipt or supporting evidence')->helperText('PDF, JPEG, or PNG. Maximum 10 MB per file.')->multiple()->disk('local')->directory('expense-receipts')->preserveFilenames()->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->maxSize(10240),
        ];
    }

    /** @param array<string, mixed> $data */
    private function createExpense(array $data): mixed
    {
        try {
            $expense = app(CreateExpenseAction::class)->execute($data, $this->actor(), $this->paths($data['attachments'] ?? []));
            Notification::make()->success()->title('Expense recorded')->body($expense->expense_number.' has been recorded.')->send();

            return $this->redirect(ExpenseResource::getUrl('view', ['record' => $expense]));
        } catch (BusinessException $exception) {
            Notification::make()->danger()->title('Expense could not be recorded')->body($exception->getMessage())->send();

            return null;
        }
    }

    /** @param Builder<Expense> $query */
    private function applyFilters(Builder $query): void
    {
        if (filled($this->filters['search'])) {
            $query->where(fn (Builder $q) => $q->where('expense_number', 'ilike', '%'.$this->filters['search'].'%')->orWhere('description', 'ilike', '%'.$this->filters['search'].'%')->orWhere('recipient_name', 'ilike', '%'.$this->filters['search'].'%'));
        }
        if (filled($this->filters['status'])) {
            $query->where('status', $this->filters['status']);
        }
        if (is_numeric($this->filters['category_id'])) {
            $query->where('expense_category_id', (int) $this->filters['category_id']);
        }
        if (filled($this->filters['currency'])) {
            $query->where('currency', strtoupper($this->filters['currency']));
        }
        if (filled($this->filters['payment_method'])) {
            $query->where('payment_method', $this->filters['payment_method']);
        }
        if (is_numeric($this->filters['job_id'])) {
            $query->where('job_id', (int) $this->filters['job_id']);
        }
        if (is_numeric($this->filters['fleet_asset_id'])) {
            $query->where('fleet_asset_id', (int) $this->filters['fleet_asset_id']);
        }
        if ($this->filters['evidence'] === 'with') {
            $query->whereHas('media', fn (Builder $q) => $q->where('collection_name', 'expense-receipts'));
        }
        if ($this->filters['evidence'] === 'without') {
            $query->whereDoesntHave('media', fn (Builder $q) => $q->where('collection_name', 'expense-receipts'));
        }
        if (filled($this->filters['from'])) {
            $query->whereDate('expense_date', '>=', $this->filters['from']);
        }
        if (filled($this->filters['until'])) {
            $query->whereDate('expense_date', '<=', $this->filters['until']);
        }
    }

    /**
     * @param  Builder<Expense>  $query
     * @return array{count:int,amounts:array<string,float>}
     */
    private function amountSummary(Builder $query): array
    {
        $count = (clone $query)->count();
        $amounts = $query->selectRaw('currency, SUM(amount) as total')->groupBy('currency')->pluck('total', 'currency')->map(fn ($amount): float => (float) $amount)->all();

        return ['count' => $count, 'amounts' => $amounts];
    }

    /** @return array{int,int} */
    private function context(): array
    {
        $actor = $this->actor();
        $access = app(AdministrationAccessService::class);
        $company = $access->activeCompany($actor);
        abort_unless($company instanceof Company && $access->canAccessActiveOperationalCompany($actor, $company->getKey(), $company->tenant_id), 403);

        return [$company->tenant_id, $company->getKey()];
    }

    /** @return array<int, string> */
    private function activeCategories(): array
    {
        return $this->categories()->where('is_active', true)->pluck('name', 'id')->all();
    }

    /** @return array<int, string> */
    public function jobs(): array
    {
        [, $companyId] = $this->context();

        return Job::query()->where('company_id', $companyId)->latest('id')->pluck('job_number', 'id')->all();
    }

    /** @return array<int, string> */
    public function fleetAssets(): array
    {
        [, $companyId] = $this->context();

        return FleetAsset::query()->where('company_id', $companyId)->orderBy('asset_number')->pluck('asset_number', 'id')->all();
    }

    /** @return array<int, string> */
    public function currencies(): array
    {
        [$tenantId, $companyId] = $this->context();

        return Expense::query()
            ->where('tenant_id', $tenantId)
            ->where('company_id', $companyId)
            ->select('currency')
            ->distinct()
            ->orderBy('currency')
            ->pluck('currency')
            ->prepend($this->companyCurrency())
            ->filter(static fn (mixed $currency): bool => is_string($currency) && $currency !== '')
            ->unique()
            ->values()
            ->all();
    }

    /** @return array<int, string> */
    public function paymentMethods(): array
    {
        [$tenantId, $companyId] = $this->context();

        return Expense::query()
            ->where('tenant_id', $tenantId)
            ->where('company_id', $companyId)
            ->whereNotNull('payment_method')
            ->select('payment_method')
            ->distinct()
            ->orderBy('payment_method')
            ->pluck('payment_method')
            ->filter(static fn (mixed $method): bool => is_string($method) && $method !== '')
            ->values()
            ->all();
    }

    private function companyCurrency(): string
    {
        $company = app(AdministrationAccessService::class)->activeCompany($this->actor());

        return is_string($company?->currency) ? $company->currency : 'GHS';
    }

    private function actor(): User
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
}
