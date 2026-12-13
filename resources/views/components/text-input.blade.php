@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'border-gray-300 focus:border-gcash-500 focus:ring-gcash-500 rounded-md shadow-sm']) }}>
