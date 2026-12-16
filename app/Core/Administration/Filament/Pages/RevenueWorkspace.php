<?php

declare(strict_types=1);

namespace App\Core\Administration\Filament\Pages;

use App\Administration\Enums\PermissionName;
use App\Administration\Services\AdministrationAccessService;
use App\Core\Administration\Filament\Resources\BillingBatches\BillingBatchResource;
use App\Core\Administration\Filament\Resources\BillingRecords\BillingRecordResource;
use App\Core\Shared\Exceptions\BusinessException;
use App\Core\Tenancy\Support\TenantContext;
use App\CRM\Models\Client;
use App\Finance\Actions\Revenue\CreateRevenueBillingAction;
use App\Finance\Enums\BillingRecordStatus;
use App\Finance\Models\BillingBatch;
use App\Finance\Models\BillingRecord;
use App\Finance\Services\RevenueWorkspaceService;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Collection;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use UnitEnum;

class RevenueWorkspace extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Revenue';

    protected static ?int $navigationSort = 20;

    protected static ?string $title = 'Revenue';

    protected static ?string $slug = 'revenue';

    protected string $view = 'filament.pages.revenue-workspace';

    public string $tab = 'all-records';

    /** @var array{client_id:string,status:string,currency:string,from:string,until:string,search:string} */
    public array $filters = [
        'client_id' => '',
        'status' => '',
        'currency' => '',
        'from' => '',
        'until' => '',
        'search' => '',
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function createBilling(array $data, CreateRevenueBillingAction $action): mixed
    {
        try {
            $clientId = $data['client_id'] ?? null;

            if (! is_numeric($clientId)) {
                throw new BusinessException('Select a client before creating billing.', 422);
            }

            $workEntryIds = is_array($data['work_entry_ids'] ?? null) ? $data['work_entry_ids'] : [];
            $waybillIds = is_array($data['waybill_ids'] ?? null) ? $data['waybill_ids'] : [];
            $notes = $data['notes'] ?? null;

            $record = $action->execute([
                'client_id' => (int) $clientId,
                'work_entry_ids' => array_values(array_map('intval', $workEntryIds)),
                'waybill_ids' => array_values(array_map('intval', $waybillIds)),
                'notes' => is_string($notes) ? $notes : null,
            ], $this->authenticatedUser());

            Notification::make()
                ->success()
                ->title('Draft billing created')
                ->body('Review the calculated charges, then record the external VAT receipt when it is issued.')
                ->send();

            return $this->redirect(BillingRecordResource::getUrl('view', ['record' => $record]));
        } catch (BusinessException $exception) {
            Notification::make()->danger()->title('Billing could not be created')->body($exception->getMessage())->send();

            return null;
        }
    }

    /** @return Collection<int, BillingRecord> */
    public function records(): Collection
    {
        [$tenantId, $companyId] = $this->activeContext();

        return app(RevenueWorkspaceService::class)
            ->recordsQuery($tenantId, $companyId, $this->filters)
            ->latest('created_at')
            ->limit(100)
            ->get();
    }

    public function getSubheading(): ?string
    {
        return 'Create billing from verified work, record external VAT receipts, and track payment status.';
    }

    public function updatedTab(): void
    {
        if ($this->tab !== 'all-records') {
            $this->filters['status'] = '';
        }
    }

    /** @return Collection<int, BillingRecord> */
    public function draftRecords(): Collection
    {
        [$tenantId, $companyId] = $this->activeContext();

        return app(RevenueWorkspaceService::class)
            ->recordsQuery($tenantId, $companyId, $this->filters)
            ->where('status', BillingRecordStatus::Draft->value)
            ->latest('created_at')
            ->get();
    }

    /** @return Collection<int, BillingRecord> */
    public function outstandingRecords(): Collection
    {
        [$tenantId, $companyId] = $this->activeContext();

        return app(RevenueWorkspaceService::class)
            ->recordsQuery($tenantId, $companyId, $this->filters)
            ->where('status', BillingRecordStatus::Issued->value)
            ->latest('issued_at')
            ->get();
    }

    /** @return Collection<int, mixed> */
    public function readyItems(): Collection
    {
        return $this->clients()
            ->flatMap(fn (Client $client): Collection => $this->readyItemsForClient((int) $client->getKey())
                ->map(fn (array $item): array => [...$item, 'client_name' => $client->display_name]))
            ->sortBy('activity_date')
            ->values();
    }

    /** @return Collection<int, Client> */
    public function clients(): Collection
    {
        [$tenantId, $companyId] = $this->activeContext();

        return Client::query()
            ->where('tenant_id', $tenantId)
            ->where('company_id', $companyId)
            ->orderByRaw('COALESCE(trading_name, legal_name)')
            ->get();
    }

    /** @return Collection<int, BillingBatch> */
    public function resumableBatches(): Collection
    {
        [$tenantId, $companyId] = $this->activeContext();

        return app(RevenueWorkspaceService::class)->resumableBatches($tenantId, $companyId);
    }

    /** @return Collection<int, BillingRecord> */
    public function paymentHistory(): Collection
    {
        [$tenantId, $companyId] = $this->activeContext();

        return app(RevenueWorkspaceService::class)->paymentHistory($tenantId, $companyId, $this->filters);
    }

    /**
     * @return array{
     *     draft:array{count:int,amounts:array<string,float>},
     *     issued:array{count:int,amounts:array<string,float>},
     *     payments:array{count:int,amounts:array<string,float>},
     *     outstanding:array{count:int,amounts:array<string,float>},
     *     ready:int
     * }
     */
    public function summary(): array
    {
        [$tenantId, $companyId] = $this->activeContext();

        return app(RevenueWorkspaceService::class)->summary($tenantId, $companyId);
    }

    /** @return list<BillingRecordStatus> */
    public function statuses(): array
    {
        return BillingRecordStatus::cases();
    }

    /** @return Collection<int, string> */
    public function currencies(): Collection
    {
        [$tenantId, $companyId] = $this->activeContext();

        return BillingRecord::query()
            ->where('tenant_id', $tenantId)
            ->where('company_id', $companyId)
            ->whereNotNull('currency')
            ->distinct()
            ->orderBy('currency')
            ->pluck('currency');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        try {
            return $user->hasPermissionTo(PermissionName::BillingRecordsView->value)
                && app(AdministrationAccessService::class)->hasActiveCompanyContext($user);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }

    public function canManageRevenue(): bool
    {
        try {
            return $this->authenticatedUser()->hasPermissionTo(PermissionName::BillingBatchesManage->value)
                && $this->authenticatedUser()->hasPermissionTo(PermissionName::BillingRecordsManage->value);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }

    public function billingBatchUrl(int $batchId): string
    {
        return BillingBatchResource::getUrl('view', ['record' => $batchId]);
    }

    public function billingRecordUrl(BillingRecord $record): string
    {
        return BillingRecordResource::getUrl('view', ['record' => $record]);
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('createBilling')
                ->label('Create Billing')
                ->icon('heroicon-o-plus')
                ->button()
                ->extraAttributes(['class' => 'atlas-primary-action'])
                ->visible(fn (): bool => $this->canManageRevenue())
                ->modalHeading('Create billing')
                ->modalDescription('Select a client, then choose verified evidence with an active Rate Agreement. Atlas will revalidate pricing before it creates a draft record.')
                ->modalSubmitAction(fn (Action $action): Action => $action
                    ->label('Create draft billing')
                    ->extraAttributes(['class' => 'atlas-primary-action']))
                ->form([
                    Select::make('client_id')
                        ->label('Client')
                        ->options(fn (): array => $this->clients()->mapWithKeys(fn (Client $client): array => [(string) $client->getKey() => $client->display_name])->all())
                        ->searchable()
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (Set $set): void {
                            $set('work_entry_ids', []);
                            $set('waybill_ids', []);
                        }),
                    CheckboxList::make('work_entry_ids')
                        ->label('Eligible Job Card work')
                        ->options(fn (Get $get): array => $this->billingOptions($get('client_id'), 'work_entry'))
                        ->descriptions(fn (Get $get): array => $this->billingOptionDescriptions($get('client_id'), 'work_entry'))
                        ->visible(fn (Get $get): bool => filled($get('client_id')))
                        ->columns(1),
                    CheckboxList::make('waybill_ids')
                        ->label('Eligible Waybills')
                        ->options(fn (Get $get): array => $this->billingOptions($get('client_id'), 'waybill'))
                        ->descriptions(fn (Get $get): array => $this->billingOptionDescriptions($get('client_id'), 'waybill'))
                        ->visible(fn (Get $get): bool => filled($get('client_id')))
                        ->columns(1),
                    Textarea::make('notes')
                        ->label('Internal notes')
                        ->rows(3)
                        ->maxLength(65535)
                        ->helperText('Optional finance context. It does not change the commercial amount.'),
                ])
                ->action(fn (array $data, CreateRevenueBillingAction $action): mixed => $this->createBilling($data, $action)),
        ];
    }

    /** @return Collection<int, mixed> */
    private function readyItemsForClient(int $clientId): Collection
    {
        [$tenantId, $companyId] = $this->activeContext();

        return app(RevenueWorkspaceService::class)->readyItems($tenantId, $companyId, $clientId);
    }

    /** @return array<string, string> */
    private function billingOptions(mixed $clientId, string $type): array
    {
        if (! is_numeric($clientId)) {
            return [];
        }

        return $this->readyItemsForClient((int) $clientId)
            ->where('type', $type)
            ->mapWithKeys(fn (array $item): array => [(string) $item['id'] => sprintf('%s · %s', $item['reference'], $item['description'])])
            ->all();
    }

    /** @return array<string, string> */
    private function billingOptionDescriptions(mixed $clientId, string $type): array
    {
        if (! is_numeric($clientId)) {
            return [];
        }

        return $this->readyItemsForClient((int) $clientId)
            ->where('type', $type)
            ->mapWithKeys(fn (array $item): array => [(string) $item['id'] => sprintf('%s %s · %s %s · %s', $item['currency'], number_format($item['rate'], 2), number_format($item['quantity'], 2), $item['unit'], $item['currency'].' '.number_format($item['amount'], 2))])
            ->all();
    }

    /** @return array{int,int} */
    private function activeContext(): array
    {
        $user = $this->authenticatedUser();
        $access = app(AdministrationAccessService::class);
        $companyId = $access->activeCompanyId($user);
        $tenantId = app(TenantContext::class)->id() ?? $user->tenant_id;

        abort_unless(is_int($companyId) && $access->canAccessActiveOperationalCompany($user, $companyId, $tenantId), 403);

        return [$tenantId, $companyId];
    }

    private function authenticatedUser(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
