@extends('errors.layout')

{{-- Rendered only when APP_DEBUG=false; with debug on, Laravel shows the stack
     trace instead. --}}
@section('code', '500')
@section('title', 'Something went wrong')
@section('message', 'Nothing was recorded. Try again. If it keeps happening, tell the shop owner.')
