<x-filament-panels::page>
    @php($summary = $this->summary())

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['label' => 'Total issued billing', 'summary' => $summary['issued'], 'detail' => 'Issued receipts, including paid and closed records'],
            ['label' => 'Payments received', 'summary' => $summary['payments'], 'detail' => 'Full payments recorded against issued VAT receipts'],
            ['label' => 'Outstanding issued balances', 'summary' => $summary['outstanding'], 'detail' => 'Issued VAT receipts awaiting full payment'],
            ['label' => 'Draft billing value', 'summary' => $summary['draft'], 'detail' => 'Not yet issued; excludes receivables'],
        ] as $metric)
            <x-atlas-card class="p-5">
                <div class="text-sm font-medium text-[var(--atlas-color-text-secondary)]">{{ $metric['label'] }}</div>
                <div class="mt-3 space-y-1 text-xl font-bold text-[var(--atlas-color-text-primary)]">
                    @forelse ($metric['summary']['amounts'] as $currency => $amount)
                        <div>{{ $currency }} {{ number_format($amount, 2) }}</div>
                    @empty
                        @if ($currency = $this->currencies()->first())
                            <div class="text-[var(--atlas-color-text-muted)]">{{ $currency }} 0.00</div>
                        @else
                            <div class="text-[var(--atlas-color-text-muted)]">No currency activity yet</div>
                        @endif
                    @endforelse
                </div>
                <div class="mt-2 text-sm text-[var(--atlas-color-text-muted)]">{{ $metric['summary']['count'] }} {{ \Illuminate\Support\Str::plural('record', $metric['summary']['count']) }} · {{ $metric['detail'] }}</div>
            </x-atlas-card>
        @endforeach
    </div>

    <section class="atlas-card overflow-hidden">
        <div class="border-b border-[var(--atlas-color-border-muted)] px-6 pt-5">
            <x-filament::tabs label="Revenue sections">
                @foreach (['all-records' => 'All records', 'ready' => 'Ready to bill', 'drafts' => 'Drafts', 'outstanding' => 'Outstanding', 'payments' => 'Payments'] as $value => $label)
                    <x-filament::tabs.item wire:click="$set('tab', '{{ $value }}')" :active="$tab === $value">{{ $label }}</x-filament::tabs.item>
                @endforeach
            </x-filament::tabs>
        </div>

        @if (in_array($tab, ['all-records', 'outstanding', 'payments'], true))
        <div class="grid gap-4 border-b border-[var(--atlas-color-border-muted)] p-5 md:grid-cols-3 xl:grid-cols-6">
            <label class="text-sm font-medium">Search<input wire:model.live.debounce.300ms="filters.search" class="atlas-filter-control mt-1" placeholder="Reference or client"></label>
            <label class="text-sm font-medium">Client<select wire:model.live="filters.client_id" class="atlas-filter-control mt-1"><option value="">All clients</option>@foreach ($this->clients() as $client)<option value="{{ $client->getKey() }}">{{ $client->display_name }}</option>@endforeach</select></label>
            @if ($tab === 'all-records')
                <label class="text-sm font-medium">Status<select wire:model.live="filters.status" class="atlas-filter-control mt-1"><option value="">All statuses</option>@foreach ($this->statuses() as $status)<option value="{{ $status->value }}">{{ $status->label() }}</option>@endforeach</select></label>
            @endif
            <label class="text-sm font-medium">Currency<input wire:model.live.debounce.300ms="filters.currency" class="atlas-filter-control mt-1" placeholder="GHS"></label>
            <label class="text-sm font-medium">From<input wire:model.live="filters.from" type="date" class="atlas-filter-control mt-1"></label>
            <label class="text-sm font-medium">Until<input wire:model.live="filters.until" type="date" class="atlas-filter-control mt-1"></label>
        </div>
        @endif

        @if ($tab === 'all-records')
            @php($records = $this->records())
            <div class="px-6 py-5"><p class="text-sm text-[var(--atlas-color-text-muted)]">Financial records mirror externally issued VAT receipts. Atlas retains the commercial snapshot but does not generate statutory invoice documents.</p></div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[880px] text-left text-sm"><thead class="bg-[var(--atlas-color-surface-muted)] text-[var(--atlas-color-text-muted)]"><tr><th class="px-6 py-3">Record</th><th class="px-4 py-3">Client</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">VAT receipt</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Payment</th><th class="px-4 py-3"></th></tr></thead><tbody>
                @forelse ($records as $record)
                    <tr class="border-t border-[var(--atlas-color-border-muted)]"><td class="px-6 py-4 font-medium">{{ $record->record_number }}</td><td class="px-4 py-4">{{ $record->client?->display_name }}</td><td class="px-4 py-4">{{ $record->currency }} {{ number_format((float) ($record->receipt_amount ?? $record->batch_amount), 2) }}</td><td class="px-4 py-4">{{ $record->external_receipt_reference ?? 'Awaiting issue' }}</td><td class="px-4 py-4"><x-filament::badge :color="match($record->status) { \App\Finance\Enums\BillingRecordStatus::Draft => 'gray', \App\Finance\Enums\BillingRecordStatus::Issued => 'warning', \App\Finance\Enums\BillingRecordStatus::Paid, \App\Finance\Enums\BillingRecordStatus::Closed => 'success' }">{{ $record->status->label() }}</x-filament::badge></td><td class="px-4 py-4">{{ $record->status === \App\Finance\Enums\BillingRecordStatus::Draft ? 'Not yet issued' : ($record->paid_at?->format('d M Y') ?? 'Outstanding') }}@if($record->payment_reference)<div class="text-xs text-[var(--atlas-color-text-muted)]">{{ $record->payment_reference }}</div>@endif</td><td class="px-4 py-4 text-right"><a class="fi-link" href="{{ $this->billingRecordUrl($record) }}">View</a></td></tr>
                @empty
                    <tr><td colspan="7" class="px-6 py-10 text-center text-[var(--atlas-color-text-muted)]">No Revenue records match these filters.</td></tr>
                @endforelse
            </tbody></table>
        </div>
        @elseif ($tab === 'ready')
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm"><thead class="bg-[var(--atlas-color-surface-muted)] text-[var(--atlas-color-text-muted)]"><tr><th class="px-6 py-3">Client</th><th class="px-4 py-3">Evidence</th><th class="px-4 py-3">Description</th><th class="px-4 py-3">Quantity</th><th class="px-4 py-3">Rate</th><th class="px-4 py-3">Amount</th></tr></thead><tbody>
                    @forelse ($this->readyItems() as $item)
                        <tr class="border-t border-[var(--atlas-color-border-muted)]"><td class="px-6 py-4 font-medium">{{ $item['client_name'] }}</td><td class="px-4 py-4">{{ $item['type'] === 'work_entry' ? 'Job Card' : 'Waybill' }} · {{ $item['reference'] }}</td><td class="px-4 py-4">{{ $item['description'] }}<div class="mt-1 text-xs text-[var(--atlas-color-text-muted)]">{{ \Carbon\CarbonImmutable::parse($item['activity_date'])->format('d M Y') }}</div></td><td class="px-4 py-4">{{ number_format($item['quantity'], 2) }} {{ $item['unit'] }}</td><td class="px-4 py-4">{{ $item['currency'] }} {{ number_format($item['rate'], 2) }}</td><td class="px-4 py-4 font-semibold">{{ $item['currency'] }} {{ number_format($item['amount'], 2) }}</td></tr>
                    @empty
                        <tr><td colspan="6" class="px-6 py-10 text-center text-[var(--atlas-color-text-muted)]">No verified, rate-resolved work is ready to bill.</td></tr>
                    @endforelse
                </tbody></table>
            </div>
        @elseif ($tab === 'drafts')
            @php($draftRecords = $this->draftRecords())
            @php($resumableBatches = $this->resumableBatches())
            <div class="divide-y divide-[var(--atlas-color-border-muted)]">
                @foreach ($draftRecords as $record)
                    <a class="flex items-center justify-between gap-4 px-6 py-4 hover:bg-[var(--atlas-color-surface-muted)]" href="{{ $this->billingRecordUrl($record) }}"><span><span class="font-medium">{{ $record->record_number }}</span><span class="ml-2 text-sm text-[var(--atlas-color-text-secondary)]">{{ $record->client?->display_name }} · {{ $record->currency }} {{ number_format((float) $record->batch_amount, 2) }}</span></span><span class="text-sm font-medium">Draft <span aria-hidden="true">→</span></span></a>
                @endforeach
                @foreach ($resumableBatches as $batch)
                    <a class="flex items-center justify-between gap-4 px-6 py-4 hover:bg-[var(--atlas-color-surface-muted)]" href="{{ $this->billingBatchUrl($batch->getKey()) }}"><span><span class="font-medium">{{ $batch->batch_number }}</span><span class="ml-2 text-sm text-[var(--atlas-color-text-secondary)]">{{ $batch->client?->display_name }} · No billing record yet</span></span><span class="text-sm font-medium">{{ $batch->status->label() }} <span aria-hidden="true">→</span></span></a>
                @endforeach
                @if ($draftRecords->isEmpty() && $resumableBatches->isEmpty())
                    <div class="px-6 py-10 text-center text-sm text-[var(--atlas-color-text-muted)]">No unfinished billing requires recovery.</div>
                @endif
            </div>
        @elseif ($tab === 'outstanding')
            @php($records = $this->outstandingRecords())
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm"><thead class="bg-[var(--atlas-color-surface-muted)] text-[var(--atlas-color-text-muted)]"><tr><th class="px-6 py-3">Record</th><th class="px-4 py-3">Client</th><th class="px-4 py-3">Issued</th><th class="px-4 py-3">Outstanding balance</th><th class="px-4 py-3"></th></tr></thead><tbody>
                    @forelse ($records as $record)
                        <tr class="border-t border-[var(--atlas-color-border-muted)]"><td class="px-6 py-4 font-medium">{{ $record->record_number }}</td><td class="px-4 py-4">{{ $record->client?->display_name }}</td><td class="px-4 py-4">{{ $record->issued_at?->format('d M Y') }}</td><td class="px-4 py-4 font-semibold">{{ $record->currency }} {{ number_format((float) $record->receipt_amount, 2) }}</td><td class="px-4 py-4 text-right"><a class="fi-link" href="{{ $this->billingRecordUrl($record) }}">View</a></td></tr>
                    @empty
                        <tr><td colspan="5" class="px-6 py-10 text-center text-[var(--atlas-color-text-muted)]">No issued VAT receipts are awaiting full payment.</td></tr>
                    @endforelse
                </tbody></table>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[680px] text-left text-sm"><thead class="bg-[var(--atlas-color-surface-muted)] text-[var(--atlas-color-text-muted)]"><tr><th class="px-6 py-3">Record</th><th class="px-4 py-3">Client</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">Payment date</th><th class="px-4 py-3">Reference</th></tr></thead><tbody>
                    @forelse ($this->paymentHistory() as $record)
                        <tr class="border-t border-[var(--atlas-color-border-muted)]"><td class="px-6 py-4 font-medium">{{ $record->record_number }}</td><td class="px-4 py-4">{{ $record->client?->display_name }}</td><td class="px-4 py-4">{{ $record->currency }} {{ number_format((float) $record->receipt_amount, 2) }}</td><td class="px-4 py-4">{{ $record->paid_at?->format('d M Y') }}</td><td class="px-4 py-4">{{ $record->payment_reference }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="px-6 py-10 text-center text-[var(--atlas-color-text-muted)]">No full payments have been recorded for these filters.</td></tr>
                    @endforelse
                </tbody></table>
            </div>
        @endif
    </section>
</x-filament-panels::page>
