<?php

declare(strict_types=1);

namespace App\Finance\Services;

use App\Core\Shared\Exceptions\BusinessException;
use App\CRM\Models\Client;
use App\Finance\Enums\BillingBatchStatus;
use App\Finance\Enums\BillingRecordStatus;
use App\Finance\Models\BillingBatch;
use App\Finance\Models\BillingRecord;
use App\Operations\Enums\JobCardApprovalStatus;
use App\Operations\Enums\WaybillStatus;
use App\Operations\Models\JobCardWorkEntry;
use App\Operations\Models\Waybill;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class RevenueWorkspaceService
{
    public function __construct(
        private readonly RateResolverService $rates,
        private readonly TruckingRateResolverService $truckingRates,
    ) {}

    /**
     * @return Collection<int, mixed>
     */
    public function readyItems(int $tenantId, int $companyId, int $clientId): Collection
    {
        return $this->readyWorkEntries($tenantId, $companyId, $clientId)
            ->merge($this->readyWaybills($tenantId, $companyId, $clientId))
            ->sortBy('activity_date')
            ->values();
    }

    /** @return Builder<BillingRecord> */
    /**
     * @param  array<string, scalar|null>  $filters
     * @return Builder<BillingRecord>
     */
    public function recordsQuery(int $tenantId, int $companyId, array $filters = []): Builder
    {
        $query = BillingRecord::query()
            ->with(['client', 'billingBatch'])
            ->where('tenant_id', $tenantId)
            ->where('company_id', $companyId);

        if (filled($filters['client_id'] ?? null)) {
            $query->where('client_id', $filters['client_id']);
        }

        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }

        if (filled($filters['currency'] ?? null)) {
            $query->where('currency', $filters['currency']);
        }

        $from = $filters['from'] ?? null;
        if (is_string($from) && filled($from)) {
            $query->whereDate('issued_at', '>=', $from);
        }

        $until = $filters['until'] ?? null;
        if (is_string($until) && filled($until)) {
            $query->whereDate('issued_at', '<=', $until);
        }

        if (filled($filters['search'] ?? null)) {
            $search = trim((string) $filters['search']);
            $query->where(function (Builder $searchQuery) use ($search): void {
                $searchQuery
                    ->where('record_number', 'ilike', "%{$search}%")
                    ->orWhere('external_receipt_reference', 'ilike', "%{$search}%")
                    ->orWhereHas('client', fn (Builder $client): Builder => $client->where('legal_name', 'ilike', "%{$search}%")->orWhere('trading_name', 'ilike', "%{$search}%"));
            });
        }

        return $query;
    }

    /** @return Collection<int, BillingBatch> */
    public function resumableBatches(int $tenantId, int $companyId): Collection
    {
        return BillingBatch::query()
            ->with('client')
            ->where('tenant_id', $tenantId)
            ->where('company_id', $companyId)
            ->whereIn('status', [BillingBatchStatus::Draft->value, BillingBatchStatus::Prepared->value])
            ->whereDoesntHave('billingRecord')
            ->latest('updated_at')
            ->get();
    }

    /**
     * @param  array<string, scalar|null>  $filters
     * @return Collection<int, BillingRecord>
     */
    public function paymentHistory(int $tenantId, int $companyId, array $filters = []): Collection
    {
        $filters['status'] = '';

        return $this->recordsQuery($tenantId, $companyId, $filters)
            ->whereIn('status', [BillingRecordStatus::Paid->value, BillingRecordStatus::Closed->value])
            ->orderByDesc('paid_at')
            ->limit(10)
            ->get();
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
    public function summary(int $tenantId, int $companyId): array
    {
        $records = BillingRecord::query()->where('tenant_id', $tenantId)->where('company_id', $companyId);

        return [
            'draft' => $this->amountSummary((clone $records)->where('status', BillingRecordStatus::Draft->value), 'batch_amount'),
            // Issued billing is cumulative: paid and closed receipts remain issued revenue.
            'issued' => $this->amountSummary((clone $records)->whereIn('status', [BillingRecordStatus::Issued->value, BillingRecordStatus::Paid->value, BillingRecordStatus::Closed->value]), 'receipt_amount'),
            'payments' => $this->amountSummary((clone $records)->whereIn('status', [BillingRecordStatus::Paid->value, BillingRecordStatus::Closed->value]), 'receipt_amount'),
            'ready' => $this->readyCount($tenantId, $companyId),
            'outstanding' => $this->amountSummary((clone $records)->where('status', BillingRecordStatus::Issued->value), 'receipt_amount'),
        ];
    }

    /**
     * @param  Builder<BillingRecord>  $query
     * @return array{count:int,amounts:array<string,float>}
     */
    private function amountSummary(Builder $query, string $amountColumn): array
    {
        $amounts = (clone $query)
            ->selectRaw("currency, SUM({$amountColumn}) as total")
            ->groupBy('currency')
            ->pluck('total', 'currency')
            ->map(fn (mixed $total): float => round((float) $total, 2))
            ->all();

        return [
            'count' => (clone $query)->count(),
            'amounts' => $amounts,
        ];
    }

    /** @return Collection<int, mixed> */
    private function readyWorkEntries(int $tenantId, int $companyId, int $clientId): Collection
    {
        return JobCardWorkEntry::query()
            ->with(['jobCard.job'])
            ->whereHas('jobCard', fn (Builder $query): Builder => $query->where([
                'tenant_id' => $tenantId,
                'company_id' => $companyId,
                'client_id' => $clientId,
                'approval_status' => JobCardApprovalStatus::Verified->value,
            ]))
            ->whereDoesntHave('billingBatchLine')
            ->get()
            ->map(function (JobCardWorkEntry $entry): ?array {
                try {
                    $rate = $this->rates->resolveForWorkEntry($entry);
                } catch (BusinessException) {
                    return null;
                }

                $hours = round((float) $entry->total_hours, 2);
                $card = $entry->jobCard;

                if ($card === null || $card->job === null) {
                    return null;
                }

                return [
                    'id' => (int) $entry->getKey(),
                    'type' => 'work_entry',
                    'reference' => (string) $card->card_number,
                    'activity_date' => (string) $card->card_date,
                    'description' => sprintf('%s · %s', $card->job->job_number ?? 'Job', $card->machine_number ?? $card->equipment_reference ?? 'Equipment'),
                    'quantity' => $hours,
                    'unit' => 'hours',
                    'rate' => (float) $rate['rate'],
                    'currency' => (string) $rate['currency'],
                    'amount' => round($hours * (float) $rate['rate'], 2),
                ];
            })
            ->filter()
            ->values();
    }

    /** @return Collection<int, mixed> */
    private function readyWaybills(int $tenantId, int $companyId, int $clientId): Collection
    {
        return Waybill::query()
            ->with('job')
            ->where(['tenant_id' => $tenantId, 'company_id' => $companyId, 'client_id' => $clientId, 'status' => WaybillStatus::Verified->value])
            ->where('number_of_trips', '>=', 1)
            ->whereHas('job', fn (Builder $query): Builder => $query->where('job_type', 'trucking'))
            ->whereDoesntHave('billingBatchLine')
            ->get()
            ->map(function (Waybill $waybill): ?array {
                try {
                    $rate = $this->truckingRates->resolveForWaybill($waybill);
                } catch (BusinessException) {
                    return null;
                }

                $trips = (float) $waybill->number_of_trips;

                return [
                    'id' => (int) $waybill->getKey(),
                    'type' => 'waybill',
                    'reference' => (string) $waybill->waybill_number,
                    'activity_date' => (string) $waybill->waybill_date,
                    'description' => sprintf('%s → %s', $waybill->pickup_point, $waybill->destination),
                    'quantity' => $trips,
                    'unit' => 'trips',
                    'rate' => (float) $rate['rate'],
                    'currency' => (string) $rate['currency'],
                    'amount' => round($trips * (float) $rate['rate'], 2),
                ];
            })
            ->filter()
            ->values();
    }

    private function readyCount(int $tenantId, int $companyId): int
    {
        return Client::query()
            ->where('tenant_id', $tenantId)
            ->where('company_id', $companyId)
            ->pluck('id')
            ->sum(fn (int $clientId): int => $this->readyItems($tenantId, $companyId, $clientId)->count());
    }
}
