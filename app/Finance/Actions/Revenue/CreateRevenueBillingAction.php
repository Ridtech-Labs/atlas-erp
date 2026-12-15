<?php

declare(strict_types=1);

namespace App\Finance\Actions\Revenue;

use App\Core\Shared\Exceptions\BusinessException;
use App\Finance\Actions\BillingBatches\AddJobCardsToBillingBatchAction;
use App\Finance\Actions\BillingBatches\AddWaybillsToBillingBatchAction;
use App\Finance\Actions\BillingBatches\CreateBillingBatchAction;
use App\Finance\Actions\BillingBatches\PrepareBillingBatchAction;
use App\Finance\Actions\BillingRecords\CreateBillingRecordAction;
use App\Finance\Models\BillingRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateRevenueBillingAction
{
    public function __construct(
        private readonly CreateBillingBatchAction $createBatch,
        private readonly AddJobCardsToBillingBatchAction $addJobCards,
        private readonly AddWaybillsToBillingBatchAction $addWaybills,
        private readonly PrepareBillingBatchAction $prepareBatch,
        private readonly CreateBillingRecordAction $createRecord,
    ) {}

    /**
     * Creates the existing Batch and Record snapshots as one business operation.
     * Rates and source eligibility are always re-evaluated by the underlying actions.
     *
     * @param  array{client_id:int|numeric-string,work_entry_ids?:list<int>,waybill_ids?:list<int>,notes?:string|null}  $data
     */
    public function execute(array $data, User $actor): BillingRecord
    {
        $workEntryIds = array_values(array_unique(array_map('intval', $data['work_entry_ids'] ?? [])));
        $waybillIds = array_values(array_unique(array_map('intval', $data['waybill_ids'] ?? [])));

        if ($workEntryIds === [] && $waybillIds === []) {
            throw new BusinessException('Select at least one eligible Job Card entry or Waybill.', 422);
        }

        return DB::transaction(function () use ($data, $actor, $workEntryIds, $waybillIds): BillingRecord {
            $batch = $this->createBatch->execute([
                'client_id' => $data['client_id'],
                'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
            ], $actor);

            if ($workEntryIds !== []) {
                $batch = $this->addJobCards->execute($batch, $workEntryIds, $actor);
            }

            if ($waybillIds !== []) {
                $batch = $this->addWaybills->execute($batch, $waybillIds, $actor);
            }

            $batch = $this->prepareBatch->execute($batch, $actor);

            return $this->createRecord->execute([
                'billing_batch_id' => $batch->getKey(),
                'notes' => $data['notes'] ?? null,
            ], $actor);
        });
    }
}
