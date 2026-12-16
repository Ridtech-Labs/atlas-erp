<x-filament-panels::page>
    @php
        $summary = $this->summary();
        $formatAmounts = static function (array $summary): string {
            if ($summary['amounts'] === []) {
                return 'GHS 0.00';
            }

            return collect($summary['amounts'])
                ->map(fn (float $amount, string $currency): string => $currency.' '.number_format($amount, 2))
                ->implode(' · ');
        };
    @endphp

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['label' => 'Total expenses', 'summary' => $summary['total'], 'detail' => 'Active paid and unpaid expenses'],
            ['label' => 'Paid expenses', 'summary' => $summary['paid'], 'detail' => 'Recorded payments'],
            ['label' => 'Unpaid expenses', 'summary' => $summary['unpaid'], 'detail' => 'Awaiting settlement'],
            ['label' => 'Expenses this month', 'summary' => $summary['this_month'], 'detail' => 'Incurred this calendar month'],
        ] as $metric)
            <x-atlas-card class="p-5">
                <p class="text-sm font-medium text-[var(--atlas-color-text-muted)]">{{ $metric['label'] }}</p>
                <p class="mt-2 text-xl font-semibold tracking-tight text-[var(--atlas-color-text-primary)]">{{ $formatAmounts($metric['summary']) }}</p>
                <p class="mt-2 text-xs text-[var(--atlas-color-text-muted)]">{{ $metric['summary']['count'] }} {{ \Illuminate\Support\Str::plural('record', $metric['summary']['count']) }} · {{ $metric['detail'] }}</p>
            </x-atlas-card>
        @endforeach
    </div>

    <section class="atlas-card overflow-hidden">
        <div class="border-b border-[var(--atlas-color-border-muted)] px-5 pt-4">
            <div class="flex flex-wrap gap-2" role="tablist">
                @foreach (['all' => 'All expenses', 'unpaid' => 'Unpaid', 'paid' => 'Paid', 'history' => 'Voided & reversed'] as $key => $label)
                    <button type="button" wire:click="$set('tab', '{{ $key }}')" class="fi-tabs-item {{ $tab === $key ? 'fi-active' : '' }}">{{ $label }}</button>
                @endforeach
            </div>
        </div>

        <div class="grid gap-3 border-b border-[var(--atlas-color-border-muted)] p-5 md:grid-cols-2 xl:grid-cols-4">
            <label class="text-sm font-medium text-[var(--atlas-color-text-muted)]">Search<input wire:model.live.debounce.350ms="filters.search" class="atlas-filter-control mt-1 block w-full" placeholder="Reference, description, recipient"></label>
            <label class="text-sm font-medium text-[var(--atlas-color-text-muted)]">Category<select wire:model.live="filters.category_id" class="atlas-filter-control mt-1 block w-full"><option value="">All categories</option>@foreach($this->categories() as $category)<option value="{{ $category->getKey() }}">{{ $category->name }}</option>@endforeach</select></label>
            <label class="text-sm font-medium text-[var(--atlas-color-text-muted)]">Currency<select wire:model.live="filters.currency" class="atlas-filter-control mt-1 block w-full"><option value="">All currencies</option>@foreach($this->currencies() as $currency)<option value="{{ $currency }}">{{ $currency }}</option>@endforeach</select></label>
            <label class="text-sm font-medium text-[var(--atlas-color-text-muted)]">Payment method<select wire:model.live="filters.payment_method" class="atlas-filter-control mt-1 block w-full"><option value="">All payment methods</option>@foreach($this->paymentMethods() as $method)<option value="{{ $method }}">{{ $method }}</option>@endforeach</select></label>
            <label class="text-sm font-medium text-[var(--atlas-color-text-muted)]">Related Job<select wire:model.live="filters.job_id" class="atlas-filter-control mt-1 block w-full"><option value="">All jobs</option>@foreach($this->jobs() as $id => $number)<option value="{{ $id }}">{{ $number }}</option>@endforeach</select></label>
            <label class="text-sm font-medium text-[var(--atlas-color-text-muted)]">Related Fleet Asset<select wire:model.live="filters.fleet_asset_id" class="atlas-filter-control mt-1 block w-full"><option value="">All fleet assets</option>@foreach($this->fleetAssets() as $id => $number)<option value="{{ $id }}">{{ $number }}</option>@endforeach</select></label>
            <label class="text-sm font-medium text-[var(--atlas-color-text-muted)]">Evidence<select wire:model.live="filters.evidence" class="atlas-filter-control mt-1 block w-full"><option value="">All records</option><option value="with">With evidence</option><option value="without">Without evidence</option></select></label>
            <div class="grid grid-cols-2 gap-2"><label class="text-sm font-medium text-[var(--atlas-color-text-muted)]">From<input type="date" wire:model.live="filters.from" class="atlas-filter-control mt-1 block w-full"></label><label class="text-sm font-medium text-[var(--atlas-color-text-muted)]">To<input type="date" wire:model.live="filters.until" class="atlas-filter-control mt-1 block w-full"></label></div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-left text-sm">
                <thead class="bg-[var(--atlas-color-surface-muted)] text-[var(--atlas-color-text-muted)]"><tr><th class="px-5 py-3">Expense</th><th class="px-4 py-3">Date</th><th class="px-4 py-3">Category</th><th class="px-4 py-3">Description</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">Payment</th><th class="px-4 py-3">Evidence</th><th class="px-4 py-3"></th></tr></thead>
                <tbody>
                    @forelse ($this->records() as $expense)
                        <tr class="border-t border-[var(--atlas-color-border-muted)]">
                            <td class="px-5 py-4"><div class="font-medium">{{ $expense->expense_number }}</div><x-filament::badge :color="match($expense->status) { \App\Finance\Enums\ExpenseStatus::Paid => 'success', \App\Finance\Enums\ExpenseStatus::Unpaid => 'warning', \App\Finance\Enums\ExpenseStatus::Voided, \App\Finance\Enums\ExpenseStatus::Reversed => 'gray' }">{{ $expense->status->label() }}</x-filament::badge></td>
                            <td class="px-4 py-4">{{ $expense->expense_date->format('d M Y') }}</td><td class="px-4 py-4">{{ $expense->category?->name }}</td><td class="px-4 py-4"><div>{{ $expense->description }}</div>@if($expense->recipient_name)<div class="mt-1 text-xs text-[var(--atlas-color-text-muted)]">{{ $expense->recipient_name }}</div>@endif</td>
                            <td class="px-4 py-4 font-semibold">{{ $expense->currency }} {{ number_format((float) $expense->amount, 2) }}</td><td class="px-4 py-4">{{ $expense->status === \App\Finance\Enums\ExpenseStatus::Paid ? $expense->paid_at?->format('d M Y') : 'Not paid' }}@if($expense->payment_reference)<div class="mt-1 text-xs text-[var(--atlas-color-text-muted)]">{{ $expense->payment_reference }}</div>@endif</td>
                            <td class="px-4 py-4">{{ $expense->getMedia('expense-receipts')->count() ? $expense->getMedia('expense-receipts')->count().' file(s)' : 'None' }}</td><td class="px-4 py-4 text-right"><a class="fi-link" href="{{ \App\Core\Administration\Filament\Resources\Expenses\ExpenseResource::getUrl('view', ['record' => $expense]) }}">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-5 py-12 text-center text-[var(--atlas-color-text-muted)]">No expenses match the current view. Add an expense or adjust the filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-filament-panels::page>
