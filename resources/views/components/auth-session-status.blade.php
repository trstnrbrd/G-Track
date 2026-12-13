@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'font-medium text-sm text-gcash-700']) }}>
        {{ $status }}
    </div>
@endif
