{{-- The four totals — cash in, cash out, service charges, transaction count —
     as a row of plain cards: a label and a figure, nothing decorative.

     Shared by Dashboard and History so the two pages can never drift apart:
     labels and order live here and nowhere else.

     Expects $totals = [
         'cash_in' => float, 'cash_out' => float,
         'service_charge' => float, 'count' => int,
     ]
     Pass 'compact' => true for the 2-column mobile grid. --}}
@php
    $compact = $compact ?? false;

    $cards = [
        ['Cash in', '₱'.number_format($totals['cash_in'], 2)],
        ['Cash out', '₱'.number_format($totals['cash_out'], 2)],
        ['Service charges', '₱'.number_format($totals['service_charge'], 2)],
        ['Transactions', number_format($totals['count'])],
    ];
@endphp

<div class="grid {{ $compact ? 'grid-cols-2 gap-2' : 'grid-cols-4 gap-3' }}">
    @foreach ($cards as [$label, $value])
        <div class="min-w-0 rounded-xl border border-gray-200 bg-surface {{ $compact ? 'px-3 py-2.5' : 'px-4 py-3' }}">
            <p class="text-xs font-medium text-gray-600">{{ $label }}</p>
            <p class="mt-0.5 truncate font-semibold tabular-nums text-gray-900 {{ $compact ? 'text-base' : 'text-xl' }}">{{ $value }}</p>
        </div>
    @endforeach
</div>
