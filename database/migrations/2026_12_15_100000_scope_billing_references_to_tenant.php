<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_batches', function (Blueprint $table): void {
            $table->dropUnique('billing_batches_batch_number_unique');
            $table->unique(['tenant_id', 'batch_number'], 'billing_batches_tenant_number_unique');
        });

        Schema::table('billing_records', function (Blueprint $table): void {
            $table->dropUnique('billing_records_record_number_unique');
            $table->unique(['tenant_id', 'record_number'], 'billing_records_tenant_number_unique');
        });
    }

    public function down(): void
    {
        Schema::table('billing_batches', function (Blueprint $table): void {
            $table->dropUnique('billing_batches_tenant_number_unique');
            $table->unique('batch_number');
        });

        Schema::table('billing_records', function (Blueprint $table): void {
            $table->dropUnique('billing_records_tenant_number_unique');
            $table->unique('record_number');
        });
    }
};
