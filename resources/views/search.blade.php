<x-app-layout>
    {{-- Global search results (SearchController). One responsive layout rather
         than separate desktop / mobile blocks: it's a single column of lists at
         every width. Transactions open the same edit modal as History. --}}

    @php
        $peso = fn ($value) => '₱'.number_format((float) $value, 2);
        $total = $results
            ? $results['transactions']->count() + $results['storeSales']->count() + $results['users']->count()
            : 0;
    @endphp

    <div class="max-w-3xl mx-auto px-4 lg:px-8 py-5 lg:py-8 pb-safe-nav">

        <form method="GET" action="{{ route('search') }}" role="search" class="mb-6">
            <label for="search-page-q" class="sr-only">Search</label>
            <div class="relative">
                <svg class="pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/>
                </svg>
                <input id="search-page-q" type="search" name="q" value="{{ $q }}" maxlength="50" autocomplete="off"
                       placeholder="Reference, mobile number or amount" @if ($q === '') autofocus @endif
                       class="h-12 w-full rounded-xl border border-gray-200 bg-surface pl-12 pr-4 text-base text-gray-900 placeholder-gray-400 focus:border-gcash-500 focus:ring-2 focus:ring-gcash-500">
            </div>
            <p class="mt-2 text-xs text-gray-600">
                Searches every day, voided transactions included{{ Auth::user()->isSuperAdmin() ? ', plus store sales and accounts' : ' and store sales' }}.
            </p>
        </form>

        @if ($results && $total === 0)
            <div class="rounded-2xl border border-gray-200 bg-surface px-6 py-10 text-center">
                <p class="text-sm font-medium text-gray-900">No matches for “{{ $q }}”</p>
                <p class="mt-1 text-sm text-gray-500">Check the digits, or try part of the reference or number.</p>
            </div>
        @endif

        @if ($results && $results['transactions']->isNotEmpty())
            <section class="mb-6">
                <div class="mb-2 flex items-baseline justify-between">
                    <h2 class="text-sm font-semibold text-gray-900">
                        Transactions <span class="font-normal text-gray-600">· {{ number_format($results['transactionCount']) }}</span>
                    </h2>
                    @if ($results['historyLink'] && $results['transactionCount'] > $results['transactions']->count())
                        <a href="{{ $results['historyLink'] }}" class="text-sm font-medium text-gcash-600 hover:text-gcash-700">See all in History</a>
                    @endif
                </div>

                <div class="overflow-hidden rounded-2xl border border-gray-200 bg-surface">
                    @foreach ($results['transactions'] as $txn)
                        <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-4 py-3 last:border-0">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-900">
                                    <span class="{{ $txn->isCashIn() ? 'text-cash-700' : 'text-gcash-700' }}">{{ $txn->isCashIn() ? 'Cash in' : 'Cash out' }}</span>
                                    <span class="text-gray-500 font-normal">· {{ $txn->created_at->format('M j, Y · g:i A') }}</span>
                                </p>
                                <p class="truncate text-xs text-gray-500">
                                    <span class="font-mono">{{ $txn->mobile_number ?: '—' }}</span>
                                    @if ($txn->displayReference())
                                        <span class="text-gray-300">·</span> <span class="font-mono">{{ $txn->displayReference() }}</span>
                                    @endif
                                    @if ($txn->user)
                                        <span class="text-gray-300">·</span> {{ $txn->user->name }}
                                    @endif
                                </p>
                            </div>
                            <div class="flex shrink-0 items-center gap-1">
                                <p @class(['text-sm font-semibold tabular-nums', 'text-gray-900' => ! $txn->isVoided(), 'text-gray-400 line-through' => $txn->isVoided()])>{{ $peso($txn->amount) }}</p>
                                <x-edit-transaction-button :transaction="$txn" class="-mr-2" />
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($results && $results['storeSales']->isNotEmpty())
            <section class="mb-6">
                <h2 class="mb-2 text-sm font-semibold text-gray-900">Store sales <span class="font-normal text-gray-600">· {{ $results['storeSales']->count() }}</span></h2>
                <div class="overflow-hidden rounded-2xl border border-gray-200 bg-surface">
                    @foreach ($results['storeSales'] as $sale)
                        <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-4 py-3 last:border-0">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-900">
                                    {{ $sale->note ?: 'Store item' }}
                                    <span class="text-gray-500 font-normal">· {{ $sale->created_at->format('M j, Y · g:i A') }}</span>
                                </p>
                                <p class="truncate text-xs text-gray-500">
                                    <span class="font-mono">{{ $sale->reference_number ?: '—' }}</span>
                                    @if ($sale->user)
                                        <span class="text-gray-300">·</span> {{ $sale->user->name }}
                                    @endif
                                </p>
                            </div>
                            <p class="shrink-0 text-sm font-semibold tabular-nums text-gray-900">{{ $peso($sale->amount) }}</p>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($results && $results['users']->isNotEmpty())
            <section class="mb-6">
                <h2 class="mb-2 text-sm font-semibold text-gray-900">Accounts <span class="font-normal text-gray-600">· {{ $results['users']->count() }}</span></h2>
                <div class="overflow-hidden rounded-2xl border border-gray-200 bg-surface">
                    @foreach ($results['users'] as $user)
                        <a href="{{ route('user-management', ['search' => $user->email]) }}"
                           class="flex items-center justify-between gap-3 border-b border-gray-100 px-4 py-3 last:border-0 hover:bg-gray-50">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-900">{{ $user->name }}</p>
                                <p class="truncate text-xs text-gray-500">{{ $user->email }}</p>
                            </div>
                            <span class="shrink-0 text-xs text-gray-500">{{ $user->isSuperAdmin() ? 'Owner' : 'Staff' }}{{ $user->isDeactivated() ? ' · Deactivated' : '' }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif
    </div>

    @include('partials.edit-transaction-modal')
</x-app-layout>
