@extends('errors.layout')

{{-- The one that matters at the counter: a phone left open past the session
     lifetime. Say plainly that nothing was saved, so staff re-enter the
     transaction instead of assuming it went through. --}}
@section('code', '419')
@section('title', 'Your session expired')
@section('message', 'Nothing was recorded. Log in again, then enter it once more.')

@section('action')
    <a href="{{ url('/login') }}"
       class="inline-flex h-12 w-full items-center justify-center rounded-xl bg-gcash-600 px-6 text-sm font-semibold text-white transition hover:bg-gcash-700">
        Log in again
    </a>
@endsection
