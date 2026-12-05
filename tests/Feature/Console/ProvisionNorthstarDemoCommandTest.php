<?php

use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Tenant;
use App\Finance\Models\BillingBatch;
use App\Finance\Models\BillingRecord;
use App\Inventory\Models\InventoryItem;
use App\Inventory\Models\StockMovement;
use App\Inventory\Models\StorageLocation;
use App\Inventory\Models\Warehouse;
use App\Operations\Models\Job;

test('the Northstar demo command provisions a repeatable connected fictional dataset', function () {
    $this->artisan('atlas:provision-northstar-demo', ['--confirm' => true])->assertSuccessful();

    $tenant = Tenant::query()->where('slug', 'northstar')->firstOrFail();
    $company = Company::query()->where('tenant_id', $tenant->id)->where('code', 'NSL-001')->firstOrFail();

    expect($company->clients()->count())->toBe(4)
        ->and(Job::query()->where('company_id', $company->id)->count())->toBe(2)
        ->and(Job::query()->where('company_id', $company->id)->where('status', 'completed')->count())->toBe(2)
        ->and(Warehouse::query()->where('company_id', $company->id)->count())->toBe(2)
        ->and(StorageLocation::query()->where('company_id', $company->id)->where('is_default', true)->count())->toBe(2)
        ->and(InventoryItem::query()->where('company_id', $company->id)->count())->toBe(6)
        ->and(StockMovement::query()->where('company_id', $company->id)->count())->toBeGreaterThan(0)
        ->and(BillingBatch::query()->where('company_id', $company->id)->where('status', 'prepared')->count())->toBe(2)
        ->and(BillingRecord::query()->where('company_id', $company->id)->where('status', 'paid')->count())->toBe(1);

    $this->artisan('atlas:provision-northstar-demo', ['--confirm' => true])->assertSuccessful();

    expect(Job::query()->where('company_id', $company->id)->count())->toBe(2)
        ->and(StockMovement::query()->where('company_id', $company->id)->count())->toBeGreaterThan(0);
});

test('the Northstar demo command requires explicit confirmation', function () {
    $this->artisan('atlas:provision-northstar-demo')->assertFailed();

    expect(Tenant::query()->where('slug', 'northstar')->exists())->toBeFalse();
});
