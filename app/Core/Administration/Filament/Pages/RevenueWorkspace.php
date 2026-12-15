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
use Filament\Notifications\Notification;
use Filament\Pages\Page;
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

    public string $tab = 'invoices';

    /** @var array{client_id:string,status:string,currency:string,from:string,until:string,search:string} */
    public array $filters = [
        'client_id' => '',
        'status' => '',
        'currency' => '',
        'from' => '',
        'until' => '',
        'search' => '',
    ];

    public string $billingClientId = '';

    /** @var list<int|string> */
    public array $workEntryIds = [];

    /** @var list<int|string> */
    public array $waybillIds = [];

    public ?string $billingNotes = null;

    public function updatedBillingClientId(): void
    {
        $this->workEntryIds = [];
        $this->waybillIds = [];
    }

    public function createBilling(CreateRevenueBillingAction $action): mixed
    {
        $this->validate([
            'billingClientId' => ['required', 'integer'],
            'workEntryIds' => ['array'],
            'waybillIds' => ['array'],
            'billingNotes' => ['nullable', 'string', 'max:65535'],
        ]);

        try {
            $record = $action->execute([
                'client_id' => (int) $this->billingClientId,
                'work_entry_ids' => array_map('intval', $this->workEntryIds),
                'waybill_ids' => array_map('intval', $this->waybillIds),
                'notes' => $this->billingNotes,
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

    /** @return Collection<int, mixed> */
    public function readyItems(): Collection
    {
        if (! is_numeric($this->billingClientId)) {
            return collect();
        }

        [$tenantId, $companyId] = $this->activeContext();

        return app(RevenueWorkspaceService::class)->readyItems($tenantId, $companyId, (int) $this->billingClientId);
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

    /** @return array{draft:int,issued:int,paid:int,ready:int,outstanding:array<string,float>} */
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
