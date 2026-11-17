{{-- resources/views/admin/manual-invoices/create.blade.php --}}
@extends('admin.layouts.app')

@section('title', 'Create Manual Invoice')
@section('header', 'Create Manual Invoice')
@section('subheader', 'Raise an offline invoice for a phone, WhatsApp, walk-in or email order')

@section('content')
@include('admin.manual-invoices._form', [
    'action' => route('admin.manual-invoices.store'),
    'submitLabel' => 'Generate Invoice',
    'financialsLocked' => false,
])
@endsection
