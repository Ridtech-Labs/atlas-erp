<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->string('expense_number', 32);
            $table->date('expense_date');
            $table->text('description');
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3);
            $table->string('recipient_name')->nullable();
            $table->foreignId('job_id')->nullable()->constrained('client_jobs')->restrictOnDelete();
            $table->foreignId('fleet_asset_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 32)->default('unpaid');
            $table->date('paid_at')->nullable();
            $table->string('payment_method', 100)->nullable();
            $table->string('payment_reference')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'expense_number'], 'expenses_tenant_number_unique');
            $table->index(['tenant_id', 'company_id', 'status']);
            $table->index(['company_id', 'expense_date']);
            $table->index(['company_id', 'expense_category_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
