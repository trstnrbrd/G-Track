@props(['session'])

{{-- A day's balance adjustments: why its closing figures differ from
     opening + transactions. Renders nothing when there are none. --}}

@if ($session->adjustments->isNotEmpty())
    <ul {{ $attributes->merge(['class' => 'space-y-1 text-xs']) }}>
        @foreach ($session->adjustments as $adjustment)
            <li class="flex items-baseline gap-2">
                <span class="shrink-0 font-semibold tabular-nums {{ $adjustment->account === 'cash' ? 'text-cash-700' : 'text-gcash-700' }}">
                    {{ $adjustment->account === 'cash' ? 'Cash' : 'GCash' }}
                    {{ $adjustment->direction === 'subtract' ? '−' : '+' }}₱{{ number_format((float) $adjustment->amount, 2) }}
                </span>
                <span class="min-w-0 text-gray-600 break-words">
                    {{ $adjustment->reason }}
                    <span class="text-gray-400">· {{ $adjustment->user?->name ?? 'Deleted user' }}, {{ $adjustment->created_at->format('g:i A') }}</span>
                </span>
            </li>
        @endforeach
    </ul>
@endif
