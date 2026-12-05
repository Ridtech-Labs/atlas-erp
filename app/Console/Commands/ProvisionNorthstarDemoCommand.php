<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Administration\Enums\RoleName;
use App\Console\Commands\Concerns\SetsDemoCompanyContext;
use App\Core\Shared\Enums\TenantStatus;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Tenant;
use App\CRM\Enums\ClientSiteStatus;
use App\CRM\Enums\ClientStatus;
use App\CRM\Enums\ClientType;
use App\CRM\Models\Client;
use App\CRM\Models\ClientContact;
use App\CRM\Models\ClientSite;
use App\Finance\Actions\BillingBatches\AddJobCardsToBillingBatchAction;
use App\Finance\Actions\BillingBatches\AddWaybillsToBillingBatchAction;
use App\Finance\Actions\BillingBatches\CreateBillingBatchAction;
use App\Finance\Actions\BillingBatches\PrepareBillingBatchAction;
use App\Finance\Actions\BillingRecords\CreateBillingRecordAction;
use App\Finance\Actions\BillingRecords\IssueBillingRecordAction;
use App\Finance\Actions\BillingRecords\MarkBillingRecordPaidAction;
use App\Finance\Actions\RateAgreements\CreateRateAgreementAction;
use App\Finance\Models\BillingBatch;
use App\Fleet\Actions\CreateJobAssetAssignmentAction;
use App\Fleet\Actions\DispatchJobAssetAssignmentAction;
use App\Fleet\Actions\ReturnJobAssetAssignmentAction;
use App\Fleet\Enums\FleetAssetCategory;
use App\Fleet\Enums\FleetAssetOperationalStatus;
use App\Fleet\Models\FleetAsset;
use App\Fleet\Models\FleetAssetType;
use App\Inventory\Actions\RecordStockMovementAction;
use App\Inventory\Enums\InventoryItemStatus;
use App\Inventory\Enums\StockMovementType;
use App\Inventory\Enums\UnitOfMeasure;
use App\Inventory\Models\InventoryItem;
use App\Inventory\Models\StorageLocation;
use App\Inventory\Models\Warehouse;
use App\Models\User;
use App\Operations\Actions\JobCards\ApproveJobCardAction;
use App\Operations\Actions\JobCards\CreateJobCardAction;
use App\Operations\Actions\JobCards\SubmitJobCardAction;
use App\Operations\Actions\JobCardWorkEntries\CreateJobCardWorkEntryAction;
use App\Operations\Actions\Jobs\ApproveJobAction;
use App\Operations\Actions\Jobs\CompleteJobAction;
use App\Operations\Actions\Jobs\CreateJobAction;
use App\Operations\Actions\Jobs\ScheduleJobAction;
use App\Operations\Actions\Jobs\StartJobAction;
use App\Operations\Actions\Jobs\SubmitJobForApprovalAction;
use App\Operations\Actions\Waybills\CreateWaybillAction;
use App\Operations\Actions\Waybills\SubmitWaybillForVerificationAction;
use App\Operations\Actions\Waybills\VerifyWaybillAction;
use App\Operations\Enums\JobPriority;
use App\Operations\Enums\JobShift;
use App\Operations\Enums\JobType;
use App\Operations\Models\Job;
use App\Operations\Models\JobCard;
use App\Operations\Models\Personnel;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProvisionNorthstarDemoCommand extends Command
{
    protected $signature = 'atlas:provision-northstar-demo {--confirm : Confirm creation in the isolated demo database}';

    protected $description = 'Provision the repeatable Northstar fictional client demonstration dataset';

    use SetsDemoCompanyContext;

    public function handle(): int
    {
        if (! $this->option('confirm')) {
            $this->error('Pass --confirm to provision the fictional demo dataset.');

            return self::FAILURE;
        }

        $database = (string) config('database.connections.'.config('database.default').'.database');
        if (! app()->environment('testing') && (! app()->environment('demo') || ! str_ends_with($database, '_demo'))) {
            $this->error('This command only runs in APP_ENV=demo against a database ending in _demo.');

            return self::FAILURE;
        }

        app(RoleAndPermissionSeeder::class)->run();

        $tenant = Tenant::query()->firstOrCreate(['slug' => 'northstar'], [
            'uuid' => (string) Str::uuid(), 'name' => 'Northstar Industrial Services',
            'email' => 'info@northstar.demo', 'phone' => '+233 30 555 0100',
            'address' => '25 Harbour Industrial Road', 'city' => 'Tema', 'country' => 'Ghana',
            'timezone' => 'Africa/Accra', 'currency' => 'GHS', 'status' => TenantStatus::Active->value,
            'brand_display_name' => 'Northstar Industrial Services', 'brand_primary_color' => '#1E3A8A',
        ]);
        $company = Company::query()->firstOrCreate(['tenant_id' => $tenant->id, 'code' => 'NSL-001'], [
            'uuid' => (string) Str::uuid(), 'name' => 'Northstar Logistics Ghana', 'legal_name' => 'Northstar Logistics Ghana Limited',
            'email' => 'operations@northstar.demo', 'phone' => '+233 30 555 0101', 'address' => '25 Harbour Industrial Road',
            'city' => 'Tema', 'country' => 'Ghana', 'timezone' => 'Africa/Accra', 'currency' => 'GHS', 'status' => 'active', 'is_default' => true,
        ]);

        $users = $this->users($tenant, $company);
        $this->setDemoCompanyContext($company);
        $personnel = $this->personnel($tenant, $company, $users['operations']);
        $clients = $this->clients($tenant, $company, $users['operations']);
        [$reachStacker, $truck] = $this->fleet($tenant, $company, $users['operations']);
        $this->warehouses($tenant, $company, $users['operations']);
        $this->inventory($tenant, $company, $users['operations'], $reachStacker, $personnel['operator']);
        $this->commercialWorkflow($clients['meridian'], $company, $users, $personnel, $reachStacker, $truck);
        $this->completeEligibleJobs($company, $users['operations']);

        $this->info('Northstar demo provisioned. Credentials are stored only in storage/app/private/demo-credentials.txt.');
        $this->table(['Area', 'Count'], [
            ['Clients', Client::query()->where('company_id', $company->id)->count()],
            ['Jobs', Job::query()->where('company_id', $company->id)->count()],
            ['Fleet assets', FleetAsset::query()->where('company_id', $company->id)->count()],
            ['Inventory items', InventoryItem::query()->where('company_id', $company->id)->count()],
        ]);

        return self::SUCCESS;
    }

    /** @return array<string, User> */
    private function users(Tenant $tenant, Company $company): array
    {
        $definitions = [
            'admin' => ['Demo', 'Administrator', 'admin@northstar.demo', RoleName::CompanyAdministrator],
            'operations' => ['Amina', 'Mensah', 'operations@northstar.demo', RoleName::OperationsManager],
            'finance' => ['Kwame', 'Boateng', 'finance@northstar.demo', RoleName::FinanceManager],
            'data_entry' => ['Esi', 'Owusu', 'dataentry@northstar.demo', RoleName::DataEntryClerk],
            'warehouse' => ['Kojo', 'Asare', 'warehouse@northstar.demo', RoleName::WarehouseManager],
        ];
        $credentials = [];
        $users = [];
        foreach ($definitions as $key => [$first, $last, $email, $role]) {
            $password = Str::password(18);
            $user = User::query()->firstOrCreate(['email' => $email], [
                'uuid' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'first_name' => $first, 'last_name' => $last,
                'phone' => '+233 30 555 01'.str_pad((string) (count($users) + 10), 2, '0', STR_PAD_LEFT),
                'status' => 'active', 'email_verified_at' => now(), 'password' => Hash::make($password),
            ]);
            $user->companies()->syncWithoutDetaching([$company->id]);
            $user->syncRoles([$role->value]);
            $users[$key] = $user;
            $credentials[] = sprintf('%s: %s', $email, $password);
        }
        $credentialPath = 'demo-credentials.txt';
        if (! Storage::disk('local')->exists($credentialPath)) {
            Storage::disk('local')->put($credentialPath, "Northstar demo credentials\n\n".implode("\n", $credentials)."\n");
            @chmod(Storage::disk('local')->path($credentialPath), 0600);
        }

        return $users;
    }

    /** @return array<string, Personnel> */
    private function personnel(Tenant $tenant, Company $company, User $actor): array
    {
        return [
            'operator' => $this->person($tenant, $company, $actor, 'Ibrahim', 'Sule', true, false),
            'driver' => $this->person($tenant, $company, $actor, 'Akosua', 'Nyarko', false, true),
            'dual' => $this->person($tenant, $company, $actor, 'Daniel', 'Ofori', true, true),
        ];
    }

    private function person(Tenant $tenant, Company $company, User $actor, string $first, string $last, bool $operator, bool $driver): Personnel
    {
        return Personnel::query()->firstOrCreate(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'first_name' => $first, 'last_name' => $last], [
            'uuid' => (string) Str::uuid(), 'phone' => '+233 24 555 '.random_int(1000, 9999), 'status' => 'active',
            'can_operate_equipment' => $operator, 'can_drive' => $driver, 'created_by' => $actor->id, 'updated_by' => $actor->id,
        ]);
    }

    /** @return array<string, Client> */
    private function clients(Tenant $tenant, Company $company, User $actor): array
    {
        $definitions = [
            'meridian' => ['MER-001', 'Meridian Port Services', 'Tema Terminal'],
            'coastal' => ['CCL-001', 'Coastal Cement Logistics', 'Takoradi Distribution Yard'],
            'golden' => ['GHC-001', 'Golden Harvest Commodities', 'Kpone Processing Site'],
            'apex' => ['ACC-001', 'Apex Cold Chain', 'Accra Cold Store'],
        ];
        $clients = [];
        foreach ($definitions as $key => [$code, $name, $siteName]) {
            $client = Client::query()->firstOrCreate(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'client_code' => $code], [
                'uuid' => (string) Str::uuid(), 'legal_name' => $name, 'trading_name' => $name, 'client_type' => ClientType::Corporate->value,
                'status' => ClientStatus::Active->value, 'email' => Str::slug($name).'@example.test', 'phone' => '+233 30 555 0200',
                'billing_address' => 'Tema, Ghana', 'physical_address' => 'Tema, Ghana', 'city' => 'Tema', 'region' => 'Greater Accra', 'country' => 'Ghana',
                'payment_terms_days' => 30, 'created_by' => $actor->id, 'updated_by' => $actor->id,
            ]);
            ClientContact::query()->firstOrCreate(['client_id' => $client->id, 'email' => Str::slug($name).'.contact@example.test'], [
                'uuid' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'company_id' => $company->id, 'first_name' => 'Demo', 'last_name' => 'Contact',
                'job_title' => 'Operations Lead', 'department' => 'Operations', 'phone' => '+233 24 555 0200', 'is_primary' => true,
                'receives_invoices' => true, 'receives_operational_updates' => true,
            ]);
            ClientSite::query()->firstOrCreate(['client_id' => $client->id, 'site_code' => $code.'-SITE'], [
                'uuid' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'company_id' => $company->id, 'name' => $siteName,
                'address_line_1' => 'Operational gate, Tema', 'city' => 'Tema', 'region' => 'Greater Accra', 'country' => 'Ghana',
                'contact_name' => 'Demo Contact', 'contact_phone' => '+233 24 555 0200', 'is_primary' => true, 'status' => ClientSiteStatus::Active->value,
            ]);
            $clients[$key] = $client;
        }

        return $clients;
    }

    /** @return array{FleetAsset, FleetAsset} */
    private function fleet(Tenant $tenant, Company $company, User $actor): array
    {
        $reachType = FleetAssetType::query()->firstOrCreate(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'name' => 'Reach Stacker'], ['uuid' => (string) Str::uuid(), 'category' => FleetAssetCategory::HeavyMachinery->value, 'is_active' => true, 'created_by' => $actor->id, 'updated_by' => $actor->id]);
        $truckType = FleetAssetType::query()->firstOrCreate(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'name' => 'Terminal Truck'], ['uuid' => (string) Str::uuid(), 'category' => FleetAssetCategory::Transport->value, 'is_active' => true, 'created_by' => $actor->id, 'updated_by' => $actor->id]);
        $reach = FleetAsset::query()->firstOrCreate(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'asset_number' => 'NS-RS-101'], ['uuid' => (string) Str::uuid(), 'fleet_asset_type_id' => $reachType->id, 'registration_number' => 'GT 4101-26', 'make' => 'Kalmar', 'model' => 'DRF450', 'operational_status' => FleetAssetOperationalStatus::Available->value, 'created_by' => $actor->id, 'updated_by' => $actor->id]);
        $truck = FleetAsset::query()->firstOrCreate(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'asset_number' => 'NS-TK-202'], ['uuid' => (string) Str::uuid(), 'fleet_asset_type_id' => $truckType->id, 'registration_number' => 'GR 2202-26', 'make' => 'Volvo', 'model' => 'FMX', 'operational_status' => FleetAssetOperationalStatus::Available->value, 'created_by' => $actor->id, 'updated_by' => $actor->id]);

        return [$reach, $truck];
    }

    private function warehouses(Tenant $tenant, Company $company, User $actor): void
    {
        foreach ([['MAIN', 'Main Operations Store'], ['YARD', 'Yard Consumables Store']] as [$code, $name]) {
            $warehouse = Warehouse::query()->firstOrCreate(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'code' => $code], ['uuid' => (string) Str::uuid(), 'name' => $name, 'notes' => 'Northstar demonstration location', 'is_active' => true, 'created_by' => $actor->id, 'updated_by' => $actor->id]);
            StorageLocation::query()->firstOrCreate(['warehouse_id' => $warehouse->id, 'code' => 'DEFAULT'], ['uuid' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'company_id' => $company->id, 'name' => 'Default location', 'is_active' => true, 'is_default' => true, 'created_by' => $actor->id, 'updated_by' => $actor->id]);
        }
    }

    private function inventory(Tenant $tenant, Company $company, User $actor, FleetAsset $asset, Personnel $operator): void
    {
        $items = [
            ['NS-FLT-001', 'Hydraulic Filter', 'Filters', UnitOfMeasure::Pieces, '5.000', '20.000'],
            ['NS-LUB-002', 'Hydraulic Oil', 'Lubricants', UnitOfMeasure::Litre, '40.000', '120.000'],
            ['NS-SAF-003', 'Safety Gloves', 'Safety', UnitOfMeasure::Pieces, '10.000', '10.000'],
            ['NS-ENG-004', 'Engine Belt', 'Spares', UnitOfMeasure::Pieces, '3.000', '3.000'],
            ['NS-CLN-005', 'Absorbent Pads', 'Consumables', UnitOfMeasure::Box, '4.000', '0.000'],
            ['NS-ELC-006', 'Work Light', 'Electrical', UnitOfMeasure::Pieces, '2.000', '8.000'],
        ];
        foreach ($items as [$code, $name, $category, $unit, $minimum, $opening]) {
            $item = InventoryItem::query()->firstOrCreate(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'code' => $code], ['uuid' => (string) Str::uuid(), 'name' => $name, 'category' => $category, 'unit_of_measure' => $unit->value, 'minimum_stock_level' => $minimum, 'status' => InventoryItemStatus::Active->value, 'created_by' => $actor->id, 'updated_by' => $actor->id]);
            if (! $item->stockMovements()->exists() && $opening !== '0.000') {
                app(RecordStockMovementAction::class)->execute($item, StockMovementType::OpeningBalance, ['quantity' => $opening, 'reference' => 'NS-OPEN-2026', 'notes' => 'Opening balance for client demonstration', 'occurred_at' => now()->subDays(14)], $actor);
            }
            if ($code === 'NS-FLT-001' && $item->stockMovements()->count() === 1) {
                app(RecordStockMovementAction::class)->execute($item, StockMovementType::Issue, ['quantity' => '3.000', 'reference' => 'NS-JOB-MACH-001', 'notes' => 'Issued to completed reach stacker job', 'fleet_asset_id' => $asset->id, 'personnel_id' => $operator->id, 'occurred_at' => now()->subDays(2)], $actor);
                app(RecordStockMovementAction::class)->execute($item, StockMovementType::AdjustmentDecrease, ['quantity' => '2.000', 'reference' => 'NS-CYCLE-COUNT', 'notes' => 'Demo cycle count variance', 'occurred_at' => now()->subDay()], $actor);
            }
        }
    }

    /**
     * @param  array<string, User>  $users
     * @param  array<string, Personnel>  $personnel
     */
    private function commercialWorkflow(Client $client, Company $company, array $users, array $personnel, FleetAsset $reachStacker, FleetAsset $truck): void
    {
        if (Job::query()->where('company_id', $company->id)->exists()) {
            return;
        }
        $site = ClientSite::query()->where('client_id', $client->id)->firstOrFail();
        $this->setDemoCompanyContext($company);
        $finance = $users['finance'];
        $operations = $users['operations'];
        $this->rates($client, $finance);

        $machinery = app(CreateJobAction::class)->execute(['client_id' => $client->id, 'client_site_id' => $site->id, 'title' => 'Container yard lifting support', 'description' => 'Reach stacker operations for vessel discharge.', 'job_type' => JobType::HeavyMachinery->value, 'priority' => JobPriority::High->value, 'planned_start_date' => now()->toDateString(), 'planned_end_date' => now()->addDay()->toDateString(), 'planned_start_time' => '08:00', 'planned_end_time' => '17:00', 'equipment_requirement' => 'Reach Stacker', 'assigned_personnel_id' => $personnel['operator']->id, 'shift' => JobShift::Day->value, 'client_reference' => 'MER-DEMO-001'], $operations);
        $machinery = app(ScheduleJobAction::class)->execute($machinery, $operations);
        $machinery = app(StartJobAction::class)->execute($machinery, $operations);
        $assignment = app(CreateJobAssetAssignmentAction::class)->execute($machinery, ['fleet_asset_id' => $reachStacker->id, 'personnel_id' => $personnel['operator']->id, 'notes' => 'Demonstration assignment'], $operations);
        $assignment = app(DispatchJobAssetAssignmentAction::class)->execute($assignment, $operations, 'Dispatched for container yard support');
        app(ReturnJobAssetAssignmentAction::class)->execute($assignment, $operations, 'Returned after safe completion');
        $card = $this->jobCard($machinery, $operations, $finance, $personnel['operator']);
        $batch = app(CreateBillingBatchAction::class)->execute(['client_id' => $client->id, 'notes' => 'Northstar machinery demonstration batch'], $finance);
        $workEntryIds = array_values(array_map(
            static fn (mixed $id): int => (int) $id,
            $card->workEntries()->pluck('id')->all(),
        ));
        $batch = app(AddJobCardsToBillingBatchAction::class)->execute($batch, $workEntryIds, $finance);
        $batch = app(PrepareBillingBatchAction::class)->execute($batch, $finance);
        $this->billingRecord($batch, $finance, 'NS-VAT-1001', 'NS-PAY-1001');

        $trucking = app(CreateJobAction::class)->execute(['client_id' => $client->id, 'client_site_id' => $site->id, 'title' => 'Tema to Takoradi container haulage', 'description' => 'Verified per-trip trucking delivery.', 'job_type' => JobType::Trucking->value, 'priority' => JobPriority::Normal->value, 'planned_start_date' => now()->toDateString(), 'planned_end_date' => now()->addDay()->toDateString(), 'planned_start_time' => '07:00', 'planned_end_time' => '18:00', 'equipment_requirement' => 'Terminal Truck', 'assigned_personnel_id' => $personnel['driver']->id, 'shift' => JobShift::Day->value, 'client_reference' => 'MER-DEMO-TRIP'], $operations);
        $trucking = app(SubmitJobForApprovalAction::class)->execute($trucking, $operations);
        $trucking = app(ApproveJobAction::class)->execute($trucking, $operations);
        $trucking = app(ScheduleJobAction::class)->execute($trucking, $operations);
        $trucking = app(StartJobAction::class)->execute($trucking, $operations);
        $waybill = app(CreateWaybillAction::class)->execute($trucking, ['waybill_number' => 'NS-WB-1001', 'waybill_date' => now()->toDateString(), 'driver_personnel_id' => $personnel['driver']->id, 'truck_number' => $truck->registration_number, 'number_of_trips' => 3, 'amount_paid' => '0.00', 'amount_paid_to_driver' => '0.00', 'pickup_point' => 'Tema', 'destination' => 'Takoradi', 'signature_name' => 'Northstar Demo Receiver', 'client_reference' => 'MER-TRIP-1001'], $operations);
        $waybill = app(SubmitWaybillForVerificationAction::class)->execute($waybill, $operations);
        $waybill = app(VerifyWaybillAction::class)->execute($waybill, $operations);
        $truckBatch = app(CreateBillingBatchAction::class)->execute(['client_id' => $client->id, 'notes' => 'Northstar trucking demonstration batch'], $finance);
        $truckBatch = app(AddWaybillsToBillingBatchAction::class)->execute($truckBatch, [$waybill->id], $finance);
        app(PrepareBillingBatchAction::class)->execute($truckBatch, $finance);
    }

    private function rates(Client $client, User $actor): void
    {
        if ($client->rateAgreements()->exists()) {
            return;
        }
        app(CreateRateAgreementAction::class)->execute(['client_id' => $client->id, 'name' => 'Meridian equipment tariff', 'reference' => 'NS-RA-HM-2026', 'effective_from' => now()->subMonth()->toDateString(), 'status' => 'active', 'lines' => [['billing_unit' => 'hourly', 'equipment_reference' => 'Reach Stacker', 'currency' => 'GHS', 'rate' => '850.00']]], $actor);
        app(CreateRateAgreementAction::class)->execute(['client_id' => $client->id, 'name' => 'Meridian trucking tariff', 'reference' => 'NS-RA-TRIP-2026', 'effective_from' => now()->subMonth()->toDateString(), 'status' => 'active', 'lines' => [['billing_unit' => 'trip', 'pickup_point' => 'Tema', 'destination' => 'Takoradi', 'currency' => 'GHS', 'rate' => '2500.00']]], $actor);
    }

    private function jobCard(Job $job, User $actor, User $reviewer, Personnel $operator): JobCard
    {
        $path = 'demo-evidence/northstar-job-card.txt';
        Storage::disk('local')->put($path, "Northstar fictional client job card evidence\n");
        $card = app(CreateJobCardAction::class)->execute($job, ['card_number' => 'NS-JC-1001', 'card_date' => now()->toDateString(), 'shift' => 'day', 'equipment_reference' => 'Reach Stacker', 'machine_number' => 'NS-RS-101', 'operator_personnel_id' => $operator->id, 'operators' => [['personnel_id' => $operator->id]], 'supervising_officer_name' => 'Northstar Site Supervisor'], $actor, [$path]);
        app(CreateJobCardWorkEntryAction::class)->execute($card, ['from_time' => '08:00', 'to_time' => '16:00', 'overtime_hours' => 0, 'vessel' => 'MV Northstar', 'work_area' => 'Berth 3', 'officer_name' => 'Northstar Site Supervisor'], $actor);
        $card->refresh();
        app(SubmitJobCardAction::class)->execute($card, $actor);
        $card->refresh()->forceFill(['client_endorsed' => true, 'client_stamped' => true])->save();
        $card->refresh();

        return app(ApproveJobCardAction::class)->execute($card, $reviewer, 'Evidence reviewed for demonstration billing.');
    }

    private function billingRecord(BillingBatch $batch, User $actor, string $receiptReference, string $paymentReference): void
    {
        $record = app(CreateBillingRecordAction::class)->execute(['billing_batch_id' => $batch->id, 'notes' => 'Northstar demo VAT receipt'], $actor);
        $path = 'demo-evidence/northstar-vat-receipt.txt';
        Storage::disk('local')->put($path, "Northstar fictional VAT receipt\n");
        $record = app(IssueBillingRecordAction::class)->execute($record, ['external_receipt_reference' => $receiptReference, 'issued_at' => now()->toDateString(), 'receipt_amount' => (string) $record->batch_amount], $actor, [$path]);
        app(MarkBillingRecordPaidAction::class)->execute($record, ['paid_at' => now()->toDateString(), 'payment_reference' => $paymentReference], $actor);
    }

    private function completeEligibleJobs(Company $company, User $actor): void
    {
        Job::query()
            ->where('company_id', $company->id)
            ->where('status', 'in_progress')
            ->get()
            ->filter(fn (Job $job): bool => $job->readyForCompletion())
            ->each(fn (Job $job): Job => app(CompleteJobAction::class)->execute($job, $actor, ['actual_end_date' => now()]));
    }
}
