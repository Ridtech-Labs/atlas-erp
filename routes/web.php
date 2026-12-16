<?php

use App\Core\Tenancy\Http\Controllers\EnterSupportTenantWorkspaceController;
use App\Core\Tenancy\Http\Controllers\ExitSupportTenantWorkspaceController;
use App\Core\Tenancy\Http\Controllers\SwitchActiveCompanyController;
use App\Core\Tenancy\Http\Controllers\TenantLoginEntryController;
use App\Core\Tenancy\Http\Controllers\TenantWorkspaceEntryController;
use App\Core\Tenancy\Support\TenantContext;
use App\Http\Controllers\Finance\BillingRecordReceiptController;
use App\Http\Controllers\Finance\ExpenseEvidenceController;
use App\Http\Controllers\Operations\JobCardEvidenceController;
use App\Http\Controllers\Operations\WaybillEvidenceController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome');

// Public branding only. The tenant identifier never establishes authenticated access.
Route::get('login/{tenant:slug}', TenantLoginEntryController::class)
    ->where('tenant', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->middleware('guest')
    ->name('atlas.tenant-login');

Route::get('workspace/{tenant:slug}', TenantWorkspaceEntryController::class)
    ->where('tenant', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->middleware(['auth', 'verified'])
    ->name('atlas.tenant-workspace');

// Retain old bookmarks without exposing the obsolete Sprint 0 dashboard.
Route::redirect('dashboard', '/admin')
    ->name('dashboard');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

Route::get('health', function (TenantContext $tenantContext) {
    return response()->json([
        'application' => config('app.name'),
        'tenant' => $tenantContext->tenant()?->only(['id', 'uuid', 'name', 'slug']),
        'status' => 'ok',
    ]);
})->middleware(['auth', 'verified', 'can:viewHealth'])->name('health');

Route::post('admin/company-context', SwitchActiveCompanyController::class)
    ->middleware(['auth', 'verified'])
    ->name('atlas.company-context.switch');

Route::post('admin/tenants/{tenant}/workspace', EnterSupportTenantWorkspaceController::class)
    ->middleware(['auth', 'verified'])
    ->name('atlas.support-workspace.enter');

Route::post('admin/workspace/exit', ExitSupportTenantWorkspaceController::class)
    ->middleware(['auth', 'verified'])
    ->name('atlas.support-workspace.exit');

Route::get('admin/billing-records/{billingRecord}/receipts/{media}', BillingRecordReceiptController::class)
    ->middleware(['auth', 'verified'])
    ->name('atlas.billing-records.receipts.show');

Route::get('admin/expenses/{expense}/evidence/{media}', ExpenseEvidenceController::class)
    ->middleware(['auth', 'verified'])
    ->name('atlas.expenses.evidence.show');

Route::get('admin/job-cards/{jobCard}/evidence/{media}', JobCardEvidenceController::class)
    ->middleware(['auth', 'verified'])
    ->name('atlas.job-cards.evidence.show');

Route::get('admin/waybills/{waybill}/evidence/{media}', WaybillEvidenceController::class)
    ->middleware(['auth', 'verified'])
    ->name('atlas.waybills.evidence.show');

require __DIR__.'/auth.php';
