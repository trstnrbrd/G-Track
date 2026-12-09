@props(['session'])

{{-- The End Day drawer count under a day's closing cash: what was counted, and
     kulang / sobra in amber when it didn't match (decision D2). Nothing for an
     open day; "not counted" for an auto-closed or pre-count day. The note, if
     any, is on hover / long-press. --}}
@php($variance = $session->cashVariance())

@if ($session->closing_cash_balance !== null)
    <span {{ $attributes->class(['block text-[11px] font-normal leading-tight']) }}
          @if ($session->count_note) title="{{ $session->count_note }}" @endif>
        @if ($variance === null)
            <span class="text-gray-500">not counted</span>
        @elseif ($variance == 0)
            <span class="text-gray-500">counted · matches</span>
        @else
            <span class="text-amber-600">
                counted ₱{{ number_format((float) $session->counted_cash, 2) }} ·
                {{ $variance < 0 ? 'short' : 'over' }} ₱{{ number_format(abs($variance), 2) }}
            </span>
        @endif
        @if ($session->count_note)
            <span class="text-gray-400" aria-hidden="true">✎</span>
        @endif
    </span>
@endif
