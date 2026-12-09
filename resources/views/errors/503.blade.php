@extends('errors.layout')

{{-- Shown while the app is in maintenance mode (`php artisan down`). --}}
@section('code', '503')
@section('title', 'GTrack is being updated')
@section('message', 'It’ll be back in a few minutes. If you were saving something just now, enter it again once it’s back.')

@section('action')
    <a href="{{ url()->current() }}"
       class="inline-flex h-12 w-full items-center justify-center rounded-xl bg-gcash-600 px-6 text-sm font-semibold text-white transition hover:bg-gcash-700">
        Try again
    </a>
@endsection
