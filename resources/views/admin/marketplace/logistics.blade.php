@extends('admin.layouts.app')

@section('title', 'Stallion King Logistics')
@section('header', 'Stallion King Logistics')
@section('subheader', 'Manage pickup origins, delivery axes, the 2026 rate card, method surcharges and vendor assignment.')

@section('content')
<div class="page-header">
    <div>
        <h1>Stallion King Logistics</h1>
        <p>{{ $pickups->count() }} pickup origin(s), {{ $axes->count() }} delivery area(s).</p>
    </div>
    <a href="{{ route('admin.marketplace.vendors.index') }}" class="btn btn-secondary">Assign to Vendors</a>
</div>

@if(session('success'))
<div class="alert alert-success" style="margin-bottom: 1rem;">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="alert alert-error" style="margin-bottom: 1rem;">{{ session('error') }}</div>
@endif
@if($errors->any())
<div class="alert alert-error" style="margin-bottom: 1rem;">
    @foreach($errors->all() as $error)
        <div>{{ $error }}</div>
    @endforeach
</div>
@endif

<!-- Pricing settings -->
<div class="page-card" style="margin-bottom: 2rem;">
    <div class="page-card-header">
        <div>
            <h3 class="page-card-title">Pricing Settings</h3>
            <p class="page-card-subtitle">Surcharge is applied to the Stallion base fee by delivery method.</p>
        </div>
    </div>
    <div class="page-card-body">
        <form method="POST" action="{{ route('admin.marketplace.logistics.settings') }}" style="display: flex; gap: 16px; flex-wrap: wrap; align-items: flex-end;">
            @csrf
            <div style="min-width: 160px;">
                <label class="form-label">Bike surcharge (%)</label>
                <input type="number" name="surcharge_bike_percent" step="0.01" min="0" max="100" value="{{ old('surcharge_bike_percent', $settings['surcharge_bike_percent']) }}" class="form-input" required>
            </div>
            <div style="min-width: 160px;">
                <label class="form-label">Shuttle surcharge (%)</label>
                <input type="number" name="surcharge_shuttle_percent" step="0.01" min="0" max="100" value="{{ old('surcharge_shuttle_percent', $settings['surcharge_shuttle_percent']) }}" class="form-input" required>
            </div>
            <div style="min-width: 160px;">
                <label class="form-label">Van surcharge (%)</label>
                <input type="number" name="surcharge_van_percent" step="0.01" min="0" max="100" value="{{ old('surcharge_van_percent', $settings['surcharge_van_percent']) }}" class="form-input" required>
            </div>
            <button type="submit" class="btn btn-primary">Save Settings</button>
        </form>
    </div>
</div>

@php $zoneDeliveryEnabled = $settings['zone_delivery_enabled'] === '1'; @endphp
<!-- Legacy zone delivery switch -->
<div class="page-card" style="margin-bottom: 2rem; border-left: 4px solid {{ $zoneDeliveryEnabled ? '#059669' : '#94a3b8' }};">
    <div class="page-card-header">
        <div>
            <h3 class="page-card-title">
                Legacy Zone Delivery Fee
                <span class="badge {{ $zoneDeliveryEnabled ? 'badge-success' : 'badge-error' }}" style="margin-left: 8px;">
                    {{ $zoneDeliveryEnabled ? 'Enabled' : 'Disabled' }}
                </span>
            </h3>
            <p class="page-card-subtitle">
                Applies to vendors that are <strong>not</strong> on Stallion King and have no Stallion pickup assigned.
                Stallion-enabled vendors always use the rate card below and are unaffected by this switch.
            </p>
        </div>
        <form method="POST" action="{{ route('admin.marketplace.logistics.zone-delivery.toggle') }}">
            @csrf
            <button type="submit" class="btn {{ $zoneDeliveryEnabled ? 'btn-secondary' : 'btn-primary' }}">
                {{ $zoneDeliveryEnabled ? 'Disable zone fee' : 'Enable zone fee' }}
            </button>
        </form>
    </div>
    <div class="page-card-body">
        @if($zoneDeliveryEnabled)
            <p style="font-size: 13px; color: #047857; margin: 0;">
                <strong>Active.</strong> Non-Stallion vendors are charged their configured delivery-zone fee at checkout.
            </p>
        @else
            <p style="font-size: 13px; color: #b45309; margin: 0;">
                <strong>Off.</strong> Non-Stallion vendors are charged <strong>no</strong> zone fee at checkout until you enable this.
            </p>
        @endif
    </div>
</div>

<!-- Pickup origins -->
<div class="page-card" style="margin-bottom: 2rem;">
    <div class="page-card-header">
        <div>
            <h3 class="page-card-title">Pickup Origins</h3>
            <p class="page-card-subtitle">Where Stallion King collects the goods.</p>
        </div>
    </div>
    <table class="data-table">
        <thead>
            <tr>
                <th>Name</th>
                <th>Slug</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            @forelse($pickups as $pickup)
            <tr>
                <td style="font-weight: 600; color: #1e293b;">{{ $pickup->name }}</td>
                <td>{{ $pickup->slug }}</td>
                <td><span class="badge {{ $pickup->is_active ? 'badge-success' : 'badge-error' }}">{{ $pickup->is_active ? 'Active' : 'Inactive' }}</span></td>
                <td>
                    <form method="POST" action="{{ route('admin.marketplace.logistics.pickups.toggle', $pickup) }}" style="display: inline;">
                        @csrf
                        <button type="submit" class="btn btn-secondary" style="padding: 4px 10px; font-size: 12px;">{{ $pickup->is_active ? 'Deactivate' : 'Activate' }}</button>
                    </form>
                </td>
            </tr>
            @empty
            <tr><td colspan="4"><div class="empty-state">No pickup origins configured.</div></td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="page-card-body" style="border-top: 1px solid #e2e8f0;">
        <form method="POST" action="{{ route('admin.marketplace.logistics.pickups.store') }}" style="display: flex; gap: 12px; flex-wrap: wrap; align-items: flex-end;">
            @csrf
            <div style="min-width: 260px;">
                <label class="form-label">New pickup origin</label>
                <input type="text" name="name" class="form-input" placeholder="e.g. Iyana Ejigbo / Ikotun / Idimu / Igando" required>
            </div>
            <div style="min-width: 120px;">
                <label class="form-label">Sort order</label>
                <input type="number" name="sort_order" min="0" class="form-input" value="0">
            </div>
            <button type="submit" class="btn btn-primary">Add Pickup Origin</button>
        </form>
    </div>
</div>

<!-- Delivery axes -->
<div class="page-card" style="margin-bottom: 2rem;">
    <div class="page-card-header">
        <div>
            <h3 class="page-card-title">Delivery Areas (Axes)</h3>
            <p class="page-card-subtitle">Destination zones and the neighbourhoods that map to them.</p>
        </div>
    </div>
    <table class="data-table">
        <thead>
            <tr>
                <th>Area</th>
                <th>Neighbourhoods</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            @forelse($axes as $axis)
            <tr>
                <td style="font-weight: 600; color: #1e293b;">{{ $axis->name }}</td>
                <td>
                    <div style="display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 6px;">
                        @forelse($axis->neighborhoods as $neighborhood)
                            <span class="badge" style="background: #f1f5f9; color: #334155; display: inline-flex; align-items: center; gap: 6px;">
                                {{ $neighborhood->name }}
                                <form method="POST" action="{{ route('admin.marketplace.logistics.neighborhoods.destroy', $neighborhood) }}" style="display: inline;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" title="Remove" style="background: none; border: none; color: #dc2626; cursor: pointer; padding: 0; line-height: 1;">&times;</button>
                                </form>
                            </span>
                        @empty
                            <span style="color: #94a3b8; font-size: 13px;">No neighbourhoods mapped.</span>
                        @endforelse
                    </div>
                    <form method="POST" action="{{ route('admin.marketplace.logistics.neighborhoods.store', $axis) }}" style="display: flex; gap: 6px; align-items: center;">
                        @csrf
                        <input type="text" name="name" class="form-input" placeholder="Add neighbourhood" style="max-width: 220px; padding: 6px 10px;" required>
                        <button type="submit" class="btn btn-secondary" style="padding: 6px 10px; font-size: 12px;">Add</button>
                    </form>
                </td>
                <td><span class="badge {{ $axis->is_active ? 'badge-success' : 'badge-error' }}">{{ $axis->is_active ? 'Active' : 'Inactive' }}</span></td>
                <td>
                    <form method="POST" action="{{ route('admin.marketplace.logistics.axes.toggle', $axis) }}" style="display: inline;">
                        @csrf
                        <button type="submit" class="btn btn-secondary" style="padding: 4px 10px; font-size: 12px;">{{ $axis->is_active ? 'Deactivate' : 'Activate' }}</button>
                    </form>
                </td>
            </tr>
            @empty
            <tr><td colspan="4"><div class="empty-state">No delivery areas configured.</div></td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="page-card-body" style="border-top: 1px solid #e2e8f0;">
        <form method="POST" action="{{ route('admin.marketplace.logistics.axes.store') }}" style="display: flex; gap: 12px; flex-wrap: wrap; align-items: flex-end;">
            @csrf
            <div style="min-width: 240px;">
                <label class="form-label">New delivery area</label>
                <input type="text" name="name" class="form-input" placeholder="e.g. Ikeja" required>
            </div>
            <div style="flex: 1; min-width: 260px;">
                <label class="form-label">Neighbourhoods (comma or line separated)</label>
                <input type="text" name="neighborhoods" class="form-input" placeholder="Ikeja, Allen Avenue, Opebi">
            </div>
            <div style="min-width: 120px;">
                <label class="form-label">Sort order</label>
                <input type="number" name="sort_order" min="0" class="form-input" value="0">
            </div>
            <button type="submit" class="btn btn-primary">Add Delivery Area</button>
        </form>
    </div>
</div>

<!-- Rate card -->
<div class="page-card">
    <div class="page-card-header">
        <div>
            <h3 class="page-card-title">Rate Card</h3>
            <p class="page-card-subtitle">Base fee per pickup origin and delivery area. Unchecked or blank means the method is unavailable on that route.</p>
        </div>
    </div>
    <form method="POST" action="{{ route('admin.marketplace.logistics.rates.update') }}">
        @csrf
        <div style="overflow-x: auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Delivery Area</th>
                        @foreach(['bike' => 'Bike', 'shuttle' => 'Shuttle', 'van' => 'Van'] as $method => $label)
                            <th colspan="2" style="text-align: center;">{{ $label }}</th>
                        @endforeach
                    </tr>
                    <tr>
                        <th></th>
                        @foreach(['bike', 'shuttle', 'van'] as $method)
                            <th style="font-size: 11px; text-transform: uppercase; color: #94a3b8;">Base fee (₦)</th>
                            <th style="font-size: 11px; text-transform: uppercase; color: #94a3b8;">Available</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($pickups as $pickup)
                        <tr style="background: #f8fafc;">
                            <td colspan="7" style="font-weight: 700; color: #0f172a;">
                                {{ $pickup->name }}
                                @if(! $pickup->is_active)<span class="badge badge-error" style="margin-left: 8px;">Inactive</span>@endif
                            </td>
                        </tr>
                        @foreach($axes as $axis)
                            <tr>
                                <td style="font-weight: 600; color: #334155;">{{ $axis->name }}</td>
                                @foreach($methods as $method)
                                    @php $rate = $rates->get($pickup->id.'.'.$axis->id.'.'.$method); @endphp
                                    <td>
                                        <input type="number" step="0.01" min="0"
                                               name="rates[{{ $pickup->id }}][{{ $axis->id }}][{{ $method }}][base_fee]"
                                               value="{{ $rate && $rate->base_fee !== null ? number_format((float) $rate->base_fee, 2, '.', '') : '' }}"
                                               class="form-input" style="min-width: 110px; padding: 6px 8px;">
                                    </td>
                                    <td style="text-align: center;">
                                        <input type="hidden" name="rates[{{ $pickup->id }}][{{ $axis->id }}][{{ $method }}][available]" value="0">
                                        <input type="checkbox" name="rates[{{ $pickup->id }}][{{ $axis->id }}][{{ $method }}][available]" value="1" @checked($rate && $rate->is_available)>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="page-card-body" style="border-top: 1px solid #e2e8f0; display: flex; justify-content: flex-end;">
            <button type="submit" class="btn btn-primary">Save Rate Card</button>
        </div>
    </form>
</div>
@endsection
