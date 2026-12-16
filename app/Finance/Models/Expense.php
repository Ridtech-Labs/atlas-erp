<?php

declare(strict_types=1);

namespace App\Finance\Models;

use App\Core\Shared\Concerns\BelongsToTenant;
use App\Core\Shared\Concerns\HasPublicUuid;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Tenant;
use App\Finance\Enums\ExpenseStatus;
use App\Fleet\Models\FleetAsset;
use App\Models\User;
use App\Operations\Models\Job;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @property Carbon $expense_date
 * @property ExpenseStatus $status
 */
class Expense extends Model implements HasMedia
{
    use BelongsToTenant;
    use HasPublicUuid;
    use InteractsWithMedia;

    protected $fillable = [
        'uuid', 'tenant_id', 'company_id', 'expense_category_id', 'expense_number', 'expense_date', 'description',
        'amount', 'currency', 'recipient_name', 'job_id', 'fleet_asset_id', 'status', 'paid_at', 'payment_method',
        'payment_reference', 'notes', 'voided_at', 'void_reason', 'reversed_at', 'reversal_reason', 'created_by',
        'updated_by', 'paid_by', 'voided_by', 'reversed_by',
    ];

    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'amount' => 'decimal:2',
            'status' => ExpenseStatus::class,
            'paid_at' => 'date',
            'voided_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('expense-receipts')
            ->useDisk((string) config('media-library.disk_name'));
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<ExpenseCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    /** @return BelongsTo<Job, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    /** @return BelongsTo<FleetAsset, $this> */
    public function fleetAsset(): BelongsTo
    {
        return $this->belongsTo(FleetAsset::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /** @return BelongsTo<User, $this> */
    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }
}
