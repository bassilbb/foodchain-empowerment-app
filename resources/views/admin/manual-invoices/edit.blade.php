{{-- resources/views/admin/manual-invoices/edit.blade.php --}}
@extends('admin.layouts.app')

@section('title', 'Edit Invoice '.$manualInvoice->invoice_number)
@section('header', 'Edit Invoice '.$manualInvoice->invoice_number)
@section('subheader', 'Update the invoice before it is settled. Paid invoices are read-only.')

@section('content')
@include('admin.manual-invoices._form', [
    'invoice' => $manualInvoice,
    'action' => route('admin.manual-invoices.update', $manualInvoice),
    'submitLabel' => 'Save Changes',
    'financialsLocked' => $manualInvoice->financials_locked,
])
@endsection
