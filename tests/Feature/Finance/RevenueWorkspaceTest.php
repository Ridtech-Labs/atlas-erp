<?php

use App\Administration\Enums\RoleName;
use App\Core\Administration\Filament\Pages\RevenueWorkspace;
use App\Core\Shared\Exceptions\BusinessException;
use App\CRM\Models\Client;
use App\Finance\Actions\BillingBatches\CreateBillingBatchAction;
use App\Finance\Actions\Revenue\CreateRevenueBillingAction;
use App\Finance\Enums\BillingBatchStatus;
use App\Finance\Enums\BillingRecordStatus;
use App\Finance\Enums\BillingUnit;
use App\Finance\Enums\RateAgreementStatus;
use App\Finance\Models\BillingBatch;
use App\Finance\Models\BillingRecord;
use App\Finance\Models\RateAgreement;
use App\Finance\Services\RevenueWorkspaceService;
use App\Operations\Enums\JobCardApprovalStatus;
use App\Operations\Enums\JobStatus;
use App\Operations\Models\Job;
use App\Operations\Models\JobCard;
use App\Operations\Models\JobCardWorkEntry;
use Illuminate\Support\Str;
use Livewire\Livewire;

function revenueWorkspaceContext(string $email = 'revenue-finance@example.test'): array
{
    test()->seedAccessControl();
    $tenant = test()->tenant();
    $company = test()->company($tenant, ['name' => 'Revenue Company']);
    $finance = test()->tenantUser($tenant, ['email' => $email], [RoleName::FinanceManager->value]);
    $finance->companies()->sync([$company->getKey()]);
    session(['active_company_id' => $company->getKey()]);
    $client = Client::factory()->create(['tenant_id' => $tenant->getKey(), 'company_id' => $company->getKey(), 'legal_name' => 'Revenue Client']);

    return [$tenant, $company, $finance, $client];
}

function revenueReadyEntry(Client $client): JobCardWorkEntry
{
    RateAgreement::factory()->create([
        'tenant_id' => $client->tenant_id,
        'company_id' => $client->company_id,
        'client_id' => $client->getKey(),
        'name' => 'Revenue hourly rate',
        'status' => RateAgreementStatus::Active,
        'effective_from' => '2026-01-01',
    ])->lines()->create([
        'equipment_reference' => 'Reach Stacker',
        'billing_unit' => BillingUnit::Hourly->value,
        'currency' => 'GHS',
        'rate' => 850.00,
    ]);

    $job = Job::factory()->create([
        'tenant_id' => $client->tenant_id,
        'company_id' => $client->company_id,
        'client_id' => $client->getKey(),
        'status' => JobStatus::InProgress,
    ]);
    $card = JobCard::factory()->create([
        'tenant_id' => $client->tenant_id,
        'company_id' => $client->company_id,
        'client_id' => $client->getKey(),
        'job_id' => $job->getKey(),
        'equipment_reference' => 'Reach Stacker',
        'card_date' => '2026-09-10',
        'approval_status' => JobCardApprovalStatus::Verified,
    ]);

    return JobCardWorkEntry::factory()->create([
        'job_card_id' => $card->getKey(),
        'from_time' => '08:00:00',
        'to_time' => '16:00:00',
        'normal_hours' => 8,
        'total_hours' => 8,
    ]);
}

test('Revenue creates one prepared commercial snapshot and one draft record from selected eligible work', function () {
    [, $company, $finance, $client] = revenueWorkspaceContext();
    $entry = revenueReadyEntry($client);

    $record = app(CreateRevenueBillingAction::class)->execute([
        'client_id' => $client->getKey(),
        'work_entry_ids' => [$entry->getKey()],
        'waybill_ids' => [],
        'notes' => 'September services',
    ], $finance);

    expect($record->status)->toBe(BillingRecordStatus::Draft)
        ->and($record->company_id)->toBe($company->getKey())
        ->and((float) $record->batch_amount)->toBe(6800.0)
        ->and($record->billingBatch->status)->toBe(BillingBatchStatus::Prepared)
        ->and($record->billingBatch->lines)->toHaveCount(1)
        ->and($entry->fresh()->billingBatchLine)->not->toBeNull()
        ->and($entry->fresh()->jobCard->fresh()->approval_status)->toBe(JobCardApprovalStatus::BillingReady);
});

test('Revenue creation rolls back the whole operation when a selected source is invalid', function () {
    [, , $finance, $client] = revenueWorkspaceContext('revenue-rollback@example.test');
    $entry = revenueReadyEntry($client);

    expect(fn () => app(CreateRevenueBillingAction::class)->execute([
        'client_id' => $client->getKey(),
        'work_entry_ids' => [$entry->getKey(), 999999],
        'waybill_ids' => [],
    ], $finance))->toThrow(BusinessException::class, 'could not be found');

    expect(BillingBatch::query()->where('client_id', $client->getKey())->count())->toBe(0)
        ->and(BillingRecord::query()->where('client_id', $client->getKey())->count())->toBe(0)
        ->and($entry->fresh()->billingBatchLine)->toBeNull();
});

test('Billing Batch and Record references are unique per tenant rather than globally', function () {
    [$tenantA, $companyA, $financeA, $clientA] = revenueWorkspaceContext('tenant-a-finance@example.test');
    $batchA = app(CreateBillingBatchAction::class)->execute(['client_id' => $clientA->getKey()], $financeA);

    $tenantB = $this->tenant(['name' => 'Second tenant']);
    $companyB = $this->company($tenantB, ['name' => 'Second company']);
    $financeB = $this->tenantUser($tenantB, ['email' => 'tenant-b-finance@example.test'], [RoleName::FinanceManager->value]);
    $financeB->companies()->sync([$companyB->getKey()]);
    $clientB = Client::factory()->create(['tenant_id' => $tenantB->getKey(), 'company_id' => $companyB->getKey()]);
    session(['active_company_id' => $companyB->getKey()]);
    $batchB = app(CreateBillingBatchAction::class)->execute(['client_id' => $clientB->getKey()], $financeB);

    expect($batchA->batch_number)->toBe('BB-00001')->and($batchB->batch_number)->toBe('BB-00001');

    BillingRecord::query()->create([
        'uuid' => (string) Str::uuid(), 'tenant_id' => $tenantA->getKey(), 'company_id' => $companyA->getKey(), 'client_id' => $clientA->getKey(), 'billing_batch_id' => $batchA->getKey(), 'record_number' => 'BR-00001', 'status' => BillingRecordStatus::Draft->value, 'batch_amount' => 1, 'currency' => 'GHS',
    ]);
    BillingRecord::query()->create([
        'uuid' => (string) Str::uuid(), 'tenant_id' => $tenantB->getKey(), 'company_id' => $companyB->getKey(), 'client_id' => $clientB->getKey(), 'billing_batch_id' => $batchB->getKey(), 'record_number' => 'BR-00001', 'status' => BillingRecordStatus::Draft->value, 'batch_amount' => 1, 'currency' => 'GHS',
    ]);

    expect(BillingRecord::query()->where('record_number', 'BR-00001')->count())->toBe(2);
});

test('Revenue is available to Finance and denied to Operations while keeping records company scoped', function () {
    [$tenant, $company, $finance, $client] = revenueWorkspaceContext('revenue-access@example.test');
    $batch = BillingBatch::factory()->create(['tenant_id' => $tenant->getKey(), 'company_id' => $company->getKey(), 'client_id' => $client->getKey()]);
    BillingRecord::factory()->create(['tenant_id' => $tenant->getKey(), 'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'billing_batch_id' => $batch->getKey()]);

    $operations = $this->tenantUser($tenant, ['email' => 'revenue-operations@example.test'], [RoleName::OperationsManager->value]);
    $operations->companies()->sync([$company->getKey()]);

    $this->actingAs($finance)->withSession(['active_company_id' => $company->getKey()])
        ->get(RevenueWorkspace::getUrl())->assertOk()->assertSee('Revenue')->assertSee('Create Billing');
    $this->actingAs($operations)->withSession(['active_company_id' => $company->getKey()])
        ->get(RevenueWorkspace::getUrl())->assertForbidden();
});

test('Revenue separates issued, outstanding, paid, and draft values by currency', function () {
    [$tenant, $company, , $client] = revenueWorkspaceContext('revenue-summary@example.test');

    $makeRecord = function (BillingRecordStatus $status, string $currency, float $amount) use ($tenant, $company, $client): void {
        $batch = BillingBatch::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'company_id' => $company->getKey(),
            'client_id' => $client->getKey(),
        ]);

        BillingRecord::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'company_id' => $company->getKey(),
            'client_id' => $client->getKey(),
            'billing_batch_id' => $batch->getKey(),
            'status' => $status,
            'currency' => $currency,
            'batch_amount' => $amount,
            'receipt_amount' => $status === BillingRecordStatus::Draft ? null : $amount,
            'issued_at' => $status === BillingRecordStatus::Draft ? null : now()->toDateString(),
            'paid_at' => in_array($status, [BillingRecordStatus::Paid, BillingRecordStatus::Closed], true) ? now()->toDateString() : null,
        ]);
    };

    $makeRecord(BillingRecordStatus::Draft, 'GHS', 100.0);
    $makeRecord(BillingRecordStatus::Issued, 'GHS', 200.0);
    $makeRecord(BillingRecordStatus::Paid, 'GHS', 300.0);
    $makeRecord(BillingRecordStatus::Closed, 'USD', 400.0);

    $summary = app(RevenueWorkspaceService::class)->summary($tenant->getKey(), $company->getKey());

    expect($summary['draft'])->toBe(['count' => 1, 'amounts' => ['GHS' => 100.0]])
        ->and($summary['issued'])->toBe(['count' => 3, 'amounts' => ['GHS' => 500.0, 'USD' => 400.0]])
        ->and($summary['payments'])->toBe(['count' => 2, 'amounts' => ['GHS' => 300.0, 'USD' => 400.0]])
        ->and($summary['outstanding'])->toBe(['count' => 1, 'amounts' => ['GHS' => 200.0]]);
});

test('Revenue page presents the compact tabs and header billing action', function () {
    [, $company, $finance] = revenueWorkspaceContext('revenue-tabs@example.test');

    $this->actingAs($finance)->withSession(['active_company_id' => $company->getKey()])
        ->get(RevenueWorkspace::getUrl())
        ->assertOk()
        ->assertSee('Create Billing')
        ->assertSee('All records')
        ->assertSee('Ready to bill')
        ->assertSee('Drafts')
        ->assertSee('Outstanding')
        ->assertSee('Payments')
        ->assertSee('atlas-primary-action', false)
        ->assertSee('atlas-filter-control', false)
        ->assertDontSee('Invoices and Payments');

    Livewire::test(RevenueWorkspace::class)
        ->mountAction('createBilling')
        ->assertActionMounted('createBilling');
});

test('Revenue tab switching clears a status filter that conflicts with a forced record state', function () {
    [, $company, $finance] = revenueWorkspaceContext('revenue-tab-switching@example.test');

    $this->actingAs($finance)->withSession(['active_company_id' => $company->getKey()]);

    Livewire::test(RevenueWorkspace::class)
        ->set('filters.status', BillingRecordStatus::Draft->value)
        ->set('tab', 'outstanding')
        ->assertSet('tab', 'outstanding')
        ->assertSet('filters.status', '');
});
