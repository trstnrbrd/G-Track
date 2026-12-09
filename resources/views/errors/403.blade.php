@extends('errors.layout')

{{-- EnsureOwner passes "This page is for the owner only." — show it when given. --}}
@section('code', '403')
@section('title', 'You can’t open this page')
@section('message', ($exception->getMessage() ?: 'Your account doesn’t have access to this page.').' Ask the shop owner if you need it.')
