<x-filament-panels::page>
    @php($summary = $this->summary())
    @php($records = $this->records())

    <section class="atlas-card p-6">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <h2 class="text-xl font-semibold text-[var(--atlas-color-text-primary)]">Revenue</h2>
                <p class="mt-1 text-sm text-[var(--atlas-color-text-secondary)]">Prepare billing from verified work, record externally issued VAT receipts, and track payment status in one place.</p>
            </div>
            @if ($this->canManageRevenue())
                <a href="#create-billing" class="fi-btn fi-btn-size-md fi-btn-color-primary">Create Billing</a>
            @endif
        </div>
    </section>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['label' => 'Ready to bill', 'value' => $summary['ready'], 'detail' => 'Verified work and Waybills not yet billed'],
            ['label' => 'Draft records', 'value' => $summary['draft'], 'detail' => 'Awaiting VAT receipt details'],
            ['label' => 'Outstanding', 'value' => collect($summary['outstanding'])->map(fn ($amount, $currency) => $currency.' '.number_format($amount, 2))->join(' · ') ?: '—', 'detail' => 'Issued VAT receipts awaiting full payment'],
            ['label' => 'Paid / closed', 'value' => $summary['paid'], 'detail' => 'Financial records settled or closed'],
        ] as $metric)
            <x-atlas-card class="p-5">
                <div class="text-sm font-medium text-[var(--atlas-color-text-secondary)]">{{ $metric['label'] }}</div>
                <div class="mt-3 text-2xl font-bold text-[var(--atlas-color-text-primary)]">{{ $metric['value'] }}</div>
                <div class="mt-2 text-sm text-[var(--atlas-color-text-muted)]">{{ $metric['detail'] }}</div>
            </x-atlas-card>
        @endforeach
    </div>

    <section class="atlas-card overflow-hidden" id="create-billing">
        <div class="border-b border-[var(--atlas-color-border)] px-6 py-5">
            <h2 class="text-lg font-semibold text-[var(--atlas-color-text-primary)]">Create Billing</h2>
            <p class="mt-1 text-sm text-[var(--atlas-color-text-muted)]">Select a client, review eligible work, and create a protected draft financial record.</p>
        </div>
        @if ($this->canManageRevenue())
            <form wire:submit="createBilling" class="space-y-5 p-6">
                <label class="block max-w-xl text-sm font-medium text-[var(--atlas-color-text-secondary)]">
                    Client
                    <select wire:model.live="billingClientId" class="fi-input mt-1 w-full">
                        <option value="">Select client</option>
                        @foreach ($this->clients() as $client)
                            <option value="{{ $client->getKey() }}">{{ $client->display_name }}</option>
                        @endforeach
                    </select>
                </label>
                @error('billingClientId') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror

                @if (filled($billingClientId))
                    <div class="overflow-x-auto rounded-lg border border-[var(--atlas-color-border)]">
                        <table class="w-full min-w-[760px] text-left text-sm">
                            <thead class="bg-[var(--atlas-color-surface-muted)] text-[var(--atlas-color-text-muted)]"><tr><th class="px-4 py-3">Select</th><th class="px-4 py-3">Evidence</th><th class="px-4 py-3">Description</th><th class="px-4 py-3">Quantity</th><th class="px-4 py-3">Rate</th><th class="px-4 py-3">Amount</th></tr></thead>
                            <tbody>
                                @forelse ($this->readyItems() as $item)
                                    <tr class="border-t border-[var(--atlas-color-border)]">
                                        <td class="px-4 py-4"><input type="checkbox" value="{{ $item['id'] }}" wire:model="{{ $item['type'] === 'work_entry' ? 'workEntryIds' : 'waybillIds' }}"></td>
                                        <td class="px-4 py-4 font-medium">{{ $item['type'] === 'work_entry' ? 'Job Card' : 'Waybill' }} · {{ $item['reference'] }}</td>
                                        <td class="px-4 py-4">{{ $item['description'] }}<div class="mt-1 text-xs text-[var(--atlas-color-text-muted)]">{{ \Carbon\CarbonImmutable::parse($item['activity_date'])->format('d M Y') }}</div></td>
                                        <td class="px-4 py-4">{{ number_format($item['quantity'], 2) }} {{ $item['unit'] }}</td>
                                        <td class="px-4 py-4">{{ $item['currency'] }} {{ number_format($item['rate'], 2) }}</td>
                                        <td class="px-4 py-4 font-semibold">{{ $item['currency'] }} {{ number_format($item['amount'], 2) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="px-4 py-10 text-center text-[var(--atlas-color-text-muted)]">No rate-resolved work is ready to bill for this client.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <p class="text-sm text-[var(--atlas-color-text-muted)]">A billing run can contain one client and one currency. Atlas recalculates rate eligibility and amounts when you create billing.</p>
                    <label class="block text-sm font-medium text-[var(--atlas-color-text-secondary)]">Internal notes <textarea wire:model="billingNotes" rows="3" class="fi-input mt-1 w-full" placeholder="Optional Finance notes"></textarea></label>
                    <div><button type="submit" class="fi-btn fi-btn-size-md fi-btn-color-primary">Create Draft Billing</button></div>
                @endif
            </form>
        @else
            <div class="p-6 text-sm text-[var(--atlas-color-text-muted)]">You can review Revenue records, but do not have permission to create or change billing.</div>
        @endif
    </section>

    @if ($this->resumableBatches()->isNotEmpty())
        <section class="atlas-card overflow-hidden">
            <div class="border-b border-[var(--atlas-color-border)] px-6 py-5"><h2 class="text-lg font-semibold text-[var(--atlas-color-text-primary)]">Unfinished Billing</h2><p class="mt-1 text-sm text-[var(--atlas-color-text-muted)]">Resume existing draft or prepared billing safely without losing historical work.</p></div>
            <div class="divide-y divide-[var(--atlas-color-border)]">
                @foreach ($this->resumableBatches() as $batch)
                    <a class="flex items-center justify-between gap-4 px-6 py-4 hover:bg-[var(--atlas-color-surface-muted)]" href="{{ $this->billingBatchUrl($batch->getKey()) }}"><span><span class="font-medium">{{ $batch->batch_number }}</span><span class="ml-2 text-sm text-[var(--atlas-color-text-secondary)]">{{ $batch->client?->display_name }}</span></span><span class="text-sm font-medium">{{ $batch->status->label() }} <span aria-hidden="true">→</span></span></a>
                @endforeach
            </div>
        </section>
    @endif

    <section class="atlas-card overflow-hidden">
        <div class="border-b border-[var(--atlas-color-border)] px-6 py-5"><h2 class="text-lg font-semibold text-[var(--atlas-color-text-primary)]">Invoices and Payments</h2><p class="mt-1 text-sm text-[var(--atlas-color-text-muted)]">Financial records mirror externally issued VAT receipts; Atlas does not generate statutory invoice documents.</p></div>
        <div class="grid gap-4 border-b border-[var(--atlas-color-border)] p-5 md:grid-cols-3 xl:grid-cols-6">
            <label class="text-sm font-medium">Search<input wire:model.live.debounce.300ms="filters.search" class="fi-input mt-1 w-full" placeholder="Reference or client"></label>
            <label class="text-sm font-medium">Client<select wire:model.live="filters.client_id" class="fi-input mt-1 w-full"><option value="">All clients</option>@foreach ($this->clients() as $client)<option value="{{ $client->getKey() }}">{{ $client->display_name }}</option>@endforeach</select></label>
            <label class="text-sm font-medium">Status<select wire:model.live="filters.status" class="fi-input mt-1 w-full"><option value="">All statuses</option>@foreach ($this->statuses() as $status)<option value="{{ $status->value }}">{{ $status->label() }}</option>@endforeach</select></label>
            <label class="text-sm font-medium">Currency<input wire:model.live.debounce.300ms="filters.currency" class="fi-input mt-1 w-full" placeholder="GHS"></label>
            <label class="text-sm font-medium">From<input wire:model.live="filters.from" type="date" class="fi-input mt-1 w-full"></label>
            <label class="text-sm font-medium">Until<input wire:model.live="filters.until" type="date" class="fi-input mt-1 w-full"></label>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[880px] text-left text-sm"><thead class="bg-[var(--atlas-color-surface-muted)] text-[var(--atlas-color-text-muted)]"><tr><th class="px-6 py-3">Invoice</th><th class="px-4 py-3">Client</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">VAT receipt</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Payment</th><th class="px-4 py-3"></th></tr></thead><tbody>
                @forelse ($records as $record)
                    <tr class="border-t border-[var(--atlas-color-border)]"><td class="px-6 py-4 font-medium">{{ $record->record_number }}</td><td class="px-4 py-4">{{ $record->client?->display_name }}</td><td class="px-4 py-4">{{ $record->currency }} {{ number_format((float) ($record->receipt_amount ?? $record->batch_amount), 2) }}</td><td class="px-4 py-4">{{ $record->external_receipt_reference ?? 'Awaiting issue' }}</td><td class="px-4 py-4">{{ $record->status->label() }}</td><td class="px-4 py-4">{{ $record->paid_at?->format('d M Y') ?? 'Outstanding' }}@if($record->payment_reference)<div class="text-xs text-[var(--atlas-color-text-muted)]">{{ $record->payment_reference }}</div>@endif</td><td class="px-4 py-4 text-right"><a class="fi-link" href="{{ $this->billingRecordUrl($record) }}">View</a></td></tr>
                @empty
                    <tr><td colspan="7" class="px-6 py-10 text-center text-[var(--atlas-color-text-muted)]">No Revenue records match these filters.</td></tr>
                @endforelse
            </tbody></table>
        </div>
    </section>

    <section class="atlas-card overflow-hidden">
        <div class="border-b border-[var(--atlas-color-border)] px-6 py-5"><h2 class="text-lg font-semibold text-[var(--atlas-color-text-primary)]">Payment History</h2><p class="mt-1 text-sm text-[var(--atlas-color-text-muted)]">Completed full payments recorded against issued VAT receipts.</p></div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[680px] text-left text-sm"><thead class="bg-[var(--atlas-color-surface-muted)] text-[var(--atlas-color-text-muted)]"><tr><th class="px-6 py-3">Invoice</th><th class="px-4 py-3">Client</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">Payment date</th><th class="px-4 py-3">Reference</th></tr></thead><tbody>
                @forelse ($this->paymentHistory() as $record)
                    <tr class="border-t border-[var(--atlas-color-border)]"><td class="px-6 py-4 font-medium">{{ $record->record_number }}</td><td class="px-4 py-4">{{ $record->client?->display_name }}</td><td class="px-4 py-4">{{ $record->currency }} {{ number_format((float) $record->receipt_amount, 2) }}</td><td class="px-4 py-4">{{ $record->paid_at?->format('d M Y') }}</td><td class="px-4 py-4">{{ $record->payment_reference }}</td></tr>
                @empty
                    <tr><td colspan="5" class="px-6 py-10 text-center text-[var(--atlas-color-text-muted)]">No full payments have been recorded for these filters.</td></tr>
                @endforelse
            </tbody></table>
        </div>
    </section>
</x-filament-panels::page>
