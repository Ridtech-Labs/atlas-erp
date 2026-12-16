<?php

use App\Administration\Enums\RoleName;
use App\Core\Administration\Filament\Pages\ExpensesWorkspace;
use App\Core\Administration\Filament\Resources\ExpenseCategories\ExpenseCategoryResource;
use App\Core\Shared\Exceptions\BusinessException;
use App\Core\Tenancy\Support\CompanyContext;
use App\Finance\Actions\Expenses\AddExpenseEvidenceAction;
use App\Finance\Actions\Expenses\CreateExpenseAction;
use App\Finance\Actions\Expenses\ProvisionDefaultExpenseCategoriesAction;
use App\Finance\Actions\Expenses\RecordExpensePaymentAction;
use App\Finance\Actions\Expenses\ReverseExpenseAction;
use App\Finance\Actions\Expenses\UpdateUnpaidExpenseAction;
use App\Finance\Actions\Expenses\VoidExpenseAction;
use App\Finance\Enums\ExpenseStatus;
use App\Finance\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

function expenseContext($test, User $user, $company, bool $support = false): void
{
    $user->companies()->syncWithoutDetaching([$company->getKey()]);
    $test->actingAs($user)->withSession(['active_company_id' => $company->getKey(), 'support_tenant_id' => $support ? $company->tenant_id : null]);
    app(CompanyContext::class)->set(null);
}

function expenseCategory($tenant, $company, array $overrides = []): ExpenseCategory
{
    return ExpenseCategory::query()->create(['tenant_id' => $tenant->getKey(), 'company_id' => $company->getKey(), 'name' => 'Fuel & lubricants', 'is_active' => true, ...$overrides]);
}

/** @return array<string, mixed> */
function expenseData(ExpenseCategory $category, array $overrides = []): array
{
    return ['expense_category_id' => $category->getKey(), 'expense_date' => now()->subDay()->toDateString(), 'description' => 'Fuel for Reach Stacker', 'amount' => '245.50', 'currency' => 'GHS', 'recipient_name' => 'Northstar Fuel', 'record_as_paid' => false, ...$overrides];
}

test('Finance records company-scoped expenses with immutable terminal lifecycle and references', function () {
    $this->seedAccessControl();
    $tenant = $this->tenant();
    $company = $this->company($tenant);
    $finance = $this->tenantUser($tenant, [], [RoleName::FinanceManager->value]);
    expenseContext($this, $finance, $company);
    $category = expenseCategory($tenant, $company);

    $expense = app(CreateExpenseAction::class)->execute(expenseData($category), $finance);
    expect($expense->expense_number)->toBe('EXP-00001')->and($expense->status)->toBe(ExpenseStatus::Unpaid)->and($expense->company_id)->toBe($company->getKey());

    $updated = app(UpdateUnpaidExpenseAction::class)->execute($expense, expenseData($category, ['description' => 'Fuel and lubricants']), $finance);
    expect($updated->description)->toBe('Fuel and lubricants');
    expect(fn () => app(RecordExpensePaymentAction::class)->execute($updated, ['paid_at' => now()->addDay()->toDateString(), 'payment_method' => 'Cash'], $finance))->toThrow(BusinessException::class, 'cannot be in the future');

    $paid = app(RecordExpensePaymentAction::class)->execute($updated, ['paid_at' => now()->toDateString(), 'payment_method' => 'Cash'], $finance);
    expect($paid->status)->toBe(ExpenseStatus::Paid)->and($paid->paid_by)->toBe($finance->getKey());
    expect(fn () => app(UpdateUnpaidExpenseAction::class)->execute($paid, expenseData($category), $finance))->toThrow(BusinessException::class, 'Only unpaid expenses');

    $reversed = app(ReverseExpenseAction::class)->execute($paid, 'Duplicate payment recorded.', $finance);
    expect($reversed->status)->toBe(ExpenseStatus::Reversed)->and($reversed->reversal_reason)->toBe('Duplicate payment recorded.');

    $unpaid = app(CreateExpenseAction::class)->execute(expenseData($category, ['description' => 'Office supplies']), $finance);
    $voided = app(VoidExpenseAction::class)->execute($unpaid, 'Supplier quotation was cancelled.', $finance);
    expect($voided->status)->toBe(ExpenseStatus::Voided)->and(Activity::query()->where('event', 'expense.reversed')->exists())->toBeTrue()->and(Activity::query()->where('event', 'expense.voided')->exists())->toBeTrue();
});

test('default categories are idempotent and Expense permissions preserve the approved Finance boundary', function () {
    $this->seedAccessControl();
    $tenant = $this->tenant();
    $company = $this->company($tenant);
    $finance = $this->tenantUser($tenant, [], [RoleName::FinanceManager->value]);
    expenseContext($this, $finance, $company);

    expect(app(ProvisionDefaultExpenseCategoriesAction::class)->execute($finance))->toBe(10)
        ->and(app(ProvisionDefaultExpenseCategoriesAction::class)->execute($finance))->toBe(0)
        ->and(ExpenseCategory::query()->where('company_id', $company->getKey())->count())->toBe(10);

    $this->get(ExpensesWorkspace::getUrl())->assertOk()->assertSee('Expenses')->assertSee('Add Expense');
    Livewire::test(ExpensesWorkspace::class)->mountAction('addExpense')->assertActionMounted('addExpense');

    $category = ExpenseCategory::query()->firstOrFail();
    $expense = app(CreateExpenseAction::class)->execute(expenseData($category), $finance);
    $accountant = $this->tenantUser($tenant, [], [RoleName::Accountant->value]);
    expenseContext($this, $accountant, $company);
    expect(Gate::forUser($accountant)->allows('view', $expense))->toBeTrue()
        ->and(Gate::forUser($accountant)->allows('void', $expense))->toBeFalse()
        ->and(fn () => app(VoidExpenseAction::class)->execute($expense, 'Not permitted.', $accountant))->toThrow(BusinessException::class, 'not allowed');

    $operations = $this->tenantUser($tenant, [], [RoleName::OperationsManager->value]);
    expenseContext($this, $operations, $company);
    expect(ExpensesWorkspace::canAccess())->toBeFalse()->and(Gate::forUser($operations)->allows('view', $expense))->toBeFalse();
    $this->get(ExpensesWorkspace::getUrl())->assertForbidden();
});

test('Expenses and private evidence remain isolated by active company and validated support workspace', function () {
    $this->seedAccessControl();
    Storage::fake('private');
    Storage::fake('local');
    $homeTenant = $this->tenant();
    $supportTenant = $this->tenant();
    $companyA = $this->company($supportTenant);
    $companyB = $this->company($supportTenant);
    $foreignTenant = $this->tenant();
    $foreignCompany = $this->company($foreignTenant);
    $finance = $this->tenantUser($supportTenant, [], [RoleName::FinanceManager->value]);
    expenseContext($this, $finance, $companyA);
    $category = expenseCategory($supportTenant, $companyA);
    $expense = app(CreateExpenseAction::class)->execute(expenseData($category), $finance);
    Storage::disk('local')->put('expense-receipts/receipt.pdf', '%PDF-1.4 receipt');
    app(AddExpenseEvidenceAction::class)->execute($expense, ['expense-receipts/receipt.pdf'], $finance);
    $media = $expense->fresh()->getFirstMedia('expense-receipts');
    expect($media?->disk)->toBe('private')->and($media?->getUrl())->toBe(route('atlas.expenses.evidence.show', ['expense' => $expense, 'media' => $media]));
    $this->get(route('atlas.expenses.evidence.show', ['expense' => $expense, 'media' => $media]))->assertOk();

    $otherFinance = $this->tenantUser($supportTenant, [], [RoleName::FinanceManager->value]);
    expenseContext($this, $otherFinance, $companyB);
    expect(Gate::forUser($otherFinance)->allows('view', $expense))->toBeFalse();
    $this->get(route('atlas.expenses.evidence.show', ['expense' => $expense, 'media' => $media]))->assertForbidden();

    $super = $this->tenantUser($homeTenant, [], [RoleName::SuperAdministrator->value]);
    expenseContext($this, $super, $companyA, true);
    expect(ExpensesWorkspace::canAccess())->toBeTrue()->and(Gate::forUser($super)->allows('view', $expense))->toBeTrue();
    $supportExpense = app(CreateExpenseAction::class)->execute(expenseData($category, ['description' => 'Support workspace expense']), $super);
    expect($supportExpense->tenant_id)->toBe($supportTenant->getKey());

    expenseContext($this, $super, $foreignCompany, true);
    expect(Gate::forUser($super)->allows('view', $expense))->toBeFalse();
});

test('Expenses workspace summaries separate currencies and exclude terminal records', function () {
    $this->seedAccessControl();
    $tenant = $this->tenant();
    $company = $this->company($tenant);
    $finance = $this->tenantUser($tenant, [], [RoleName::FinanceManager->value]);
    expenseContext($this, $finance, $company);
    $category = expenseCategory($tenant, $company);
    app(CreateExpenseAction::class)->execute(expenseData($category, ['amount' => '100.00']), $finance);
    app(CreateExpenseAction::class)->execute(expenseData($category, ['amount' => '200.00', 'currency' => 'USD', 'record_as_paid' => true, 'paid_at' => now()->toDateString(), 'payment_method' => 'Cash']), $finance);
    $voided = app(CreateExpenseAction::class)->execute(expenseData($category, ['amount' => '300.00']), $finance);
    app(VoidExpenseAction::class)->execute($voided, 'Cancelled.', $finance);

    $summary = app(ExpensesWorkspace::class)->summary();
    expect($summary['total']['amounts'])->toBe(['GHS' => 100.0, 'USD' => 200.0])
        ->and($summary['paid']['amounts'])->toBe(['USD' => 200.0])
        ->and($summary['unpaid']['amounts'])->toBe(['GHS' => 100.0]);
});

test('Expense navigation follows the Finance permission boundary and highlights its active pages', function () {
    $this->seedAccessControl();
    $tenant = $this->tenant();
    $company = $this->company($tenant);
    $expensesUrl = ExpensesWorkspace::getUrl();
    $categoriesUrl = ExpenseCategoryResource::getUrl('index');

    $finance = $this->tenantUser($tenant, [], [RoleName::FinanceManager->value]);
    expenseContext($this, $finance, $company);
    expect(view('filament.hooks.sidebar-navigation')->render())
        ->toContain($expensesUrl)
        ->toContain($categoriesUrl);
    $this->get('/admin')
        ->assertOk()
        ->assertSee($expensesUrl, escape: false)
        ->assertSee($categoriesUrl, escape: false);

    $this->get($expensesUrl)
        ->assertOk()
        ->assertSee('atlas-sidebar-item is-active', escape: false);

    $companyAdmin = $this->tenantUser($tenant, [], [RoleName::CompanyAdministrator->value]);
    expenseContext($this, $companyAdmin, $company);
    expect(view('filament.hooks.sidebar-navigation')->render())
        ->toContain($expensesUrl)
        ->toContain($categoriesUrl);
    $this->get('/admin')
        ->assertOk()
        ->assertSee($expensesUrl, escape: false)
        ->assertSee($categoriesUrl, escape: false);

    $accountant = $this->tenantUser($tenant, [], [RoleName::Accountant->value]);
    expenseContext($this, $accountant, $company);
    expect(view('filament.hooks.sidebar-navigation')->render())
        ->toContain($expensesUrl)
        ->not->toContain($categoriesUrl);
    $this->get('/admin')
        ->assertOk()
        ->assertSee($expensesUrl, escape: false);
    $this->get($categoriesUrl)->assertForbidden();

    foreach ([RoleName::OperationsManager, RoleName::DataEntryClerk, RoleName::WarehouseManager] as $role) {
        $user = $this->tenantUser($tenant, [], [$role->value]);
        expenseContext($this, $user, $company);
        expect(view('filament.hooks.sidebar-navigation')->render())
            ->not->toContain($expensesUrl)
            ->not->toContain($categoriesUrl);
        $this->get($expensesUrl)->assertForbidden();
        $this->get($categoriesUrl)->assertForbidden();
    }
});

test('Expenses workspace exposes the approved operational filters and scopes their values to the active company', function () {
    $this->seedAccessControl();
    $tenant = $this->tenant();
    $company = $this->company($tenant);
    $finance = $this->tenantUser($tenant, [], [RoleName::FinanceManager->value]);
    expenseContext($this, $finance, $company);
    $category = expenseCategory($tenant, $company);
    app(CreateExpenseAction::class)->execute(expenseData($category, ['currency' => 'USD', 'record_as_paid' => true, 'paid_at' => now()->toDateString(), 'payment_method' => 'Mobile money', 'payment_reference' => 'MOMO-001']), $finance);

    $this->get(ExpensesWorkspace::getUrl())
        ->assertOk()
        ->assertSee('Payment method')
        ->assertSee('Related Job')
        ->assertSee('Related Fleet Asset')
        ->assertSee('All currencies')
        ->assertSee('Mobile money');

    $component = Livewire::test(ExpensesWorkspace::class)
        ->set('filters.currency', 'USD')
        ->set('filters.payment_method', 'Mobile money');

    expect($component->instance()->records())->toHaveCount(1)
        ->and($component->instance()->records()->first()?->currency)->toBe('USD');
});
