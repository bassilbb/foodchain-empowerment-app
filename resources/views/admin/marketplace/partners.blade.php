@extends('admin.layouts.app')

@section('title', 'Our Partners')
@section('header', 'Our Partners')
@section('subheader', 'Manage the partners and sponsors shown on the public Partners page.')

@section('content')
<div class="page-header">
    <div>
        <h1>Our Partners</h1>
        <p>{{ number_format($partners->count()) }} partner(s).</p>
    </div>
    <a href="{{ route('marketplace.partners') }}" target="_blank" class="btn btn-secondary">View public page</a>
</div>

@if(session('success'))
<div class="alert alert-success" style="margin-bottom: 1rem;">{{ session('success') }}</div>
@endif

@if($errors->any())
<div class="alert alert-error" style="margin-bottom: 1rem;">
    Please fix the following:
    <ul style="margin: 6px 0 0 18px;">
        @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
</div>
@endif

<!-- Create form -->
<div class="page-card" style="margin-bottom: 2rem;">
    <div class="page-card-header">
        <div>
            <h3 class="page-card-title">Add Partner</h3>
            <p class="page-card-subtitle">Upload a logo or link to one hosted elsewhere</p>
        </div>
    </div>
    <div class="page-card-body">
        <form method="POST" action="{{ route('admin.marketplace.partners.store') }}" enctype="multipart/form-data" style="display: flex; gap: 16px; flex-wrap: wrap; align-items: flex-end;">
            @csrf
            <div style="flex: 1; min-width: 200px;">
                <label class="form-label">Name *</label>
                <input type="text" name="name" required class="form-input" placeholder="e.g., Nigerian Export Promotions Council">
            </div>
            <div style="flex: 1; min-width: 220px;">
                <label class="form-label">Logo file</label>
                <input type="file" name="logo" accept="image/*" class="form-input">
            </div>
            <div style="flex: 1; min-width: 220px;">
                <label class="form-label">Logo URL</label>
                <input type="url" name="logo_url" class="form-input" placeholder="https://example.com/logo.png">
            </div>
            <div style="flex: 1; min-width: 220px;">
                <label class="form-label">Website</label>
                <input type="url" name="website_url" class="form-input" placeholder="https://example.com">
            </div>
            <div style="flex: 2; min-width: 280px;">
                <label class="form-label">Description</label>
                <input type="text" name="description" class="form-input" placeholder="Short note about the partnership">
            </div>
            <div style="width: 110px;">
                <label class="form-label">Order</label>
                <input type="number" name="sort_order" min="0" value="0" class="form-input">
            </div>
            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; padding-bottom: 10px;">
                <input type="checkbox" name="is_active" value="1" checked>
                <span style="font-weight: 500; color: #475569;">Active</span>
            </label>
            <div style="width: 180px;">
                <label class="form-label">Status</label>
                <select name="status" class="form-input">
                    <option value="draft">Draft</option>
                    <option value="published">Published</option>
                    <option value="unpublished">Unpublished</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Create Partner</button>
        </form>
    </div>
</div>

<!-- List -->
<div class="page-card">
    <div class="page-card-header">
        <div>
            <h3 class="page-card-title">All Partners</h3>
            <p class="page-card-subtitle">Click Edit to modify a partner</p>
        </div>
    </div>
    <table class="data-table">
        <thead>
            <tr>
                <th>Partner</th>
                <th>Website</th>
                <th>Order</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($partners as $partner)
            @php($logoSrc = $partner->logoSrc())
            <tr>
                <td>
                    <div style="display: flex; align-items: center; gap: 12px;">
                        @if($logoSrc)
                            <img src="{{ $logoSrc }}" alt="{{ $partner->name }}" style="width: 56px; height: 40px; object-fit: contain; background: #f8fafc; border-radius: 8px; padding: 4px;">
                        @else
                            <span style="width: 56px; height: 40px; display: inline-flex; align-items: center; justify-content: center; background: #ecfdf5; color: #059669; border-radius: 8px; font-weight: 700;">{{ strtoupper(substr($partner->name, 0, 1)) }}</span>
                        @endif
                        <div>
                            <div style="font-weight: 600; color: #1e293b;">{{ $partner->name }}</div>
                            @if($partner->description)
                                <div style="font-size: 12px; color: #64748b;">{{ \Illuminate\Support\Str::limit($partner->description, 70) }}</div>
                            @endif
                        </div>
                    </div>
                </td>
                <td style="color: #64748b;">
                    @if($partner->website_url)
                        <a href="{{ $partner->website_url }}" target="_blank" rel="noopener" style="color: #059669;">{{ \Illuminate\Support\Str::limit(preg_replace('#^https?://#', '', $partner->website_url), 30) }}</a>
                    @else
                        —
                    @endif
                </td>
                <td><span class="badge badge-primary">{{ $partner->sort_order }}</span></td>
                <td>
                    <span class="badge {{ $partner->is_active ? 'badge-success' : 'badge-error' }}">
                        {{ $partner->is_active ? 'Active' : 'Inactive' }}
                    </span>
                    <span class="badge {{ $partner->status === 'published' ? 'badge-success' : ($partner->status === 'draft' ? 'badge-warning' : 'badge-secondary') }}" style="margin-left: 4px;">
                        {{ ucfirst($partner->status) }}
                    </span>
                </td>
                <td>
                    <button type="button" class="action-link" onclick="toggleEdit({{ $partner->id }})">Edit</button>
                    <form method="POST" action="{{ route('admin.marketplace.partners.destroy', $partner) }}" style="display: inline;" onsubmit="return confirm('Remove this partner?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="action-link" style="color: #dc2626;">Delete</button>
                    </form>
                </td>
            </tr>
            <tr id="edit-{{ $partner->id }}" style="display: none; background: #f8fafc;">
                <td colspan="5">
                    <form method="POST" action="{{ route('admin.marketplace.partners.update', $partner) }}" enctype="multipart/form-data" style="display: flex; gap: 16px; flex-wrap: wrap; align-items: flex-end;">
                        @csrf
                        @method('PUT')
                        <div style="flex: 1; min-width: 180px;">
                            <label class="form-label">Name</label>
                            <input type="text" name="name" value="{{ $partner->name }}" required class="form-input">
                        </div>
                        <div style="flex: 1; min-width: 200px;">
                            <label class="form-label">Replace logo</label>
                            <input type="file" name="logo" accept="image/*" class="form-input">
                        </div>
                        <div style="flex: 1; min-width: 200px;">
                            <label class="form-label">Logo URL</label>
                            <input type="url" name="logo_url" value="{{ $partner->logo_url }}" class="form-input" placeholder="https://example.com/logo.png">
                        </div>
                        <div style="flex: 1; min-width: 200px;">
                            <label class="form-label">Website</label>
                            <input type="url" name="website_url" value="{{ $partner->website_url }}" class="form-input">
                        </div>
                        <div style="flex: 2; min-width: 240px;">
                            <label class="form-label">Description</label>
                            <input type="text" name="description" value="{{ $partner->description }}" class="form-input">
                        </div>
                        <div style="width: 100px;">
                            <label class="form-label">Order</label>
                            <input type="number" name="sort_order" min="0" value="{{ $partner->sort_order }}" class="form-input">
                        </div>
                        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; padding-bottom: 10px;">
                            <input type="checkbox" name="is_active" value="1" {{ $partner->is_active ? 'checked' : '' }}>
                            <span style="font-weight: 500; color: #475569;">Active</span>
                        </label>
                        <div style="width: 160px;">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-input">
                                <option value="draft" {{ $partner->status === 'draft' ? 'selected' : '' }}>Draft</option>
                                <option value="published" {{ $partner->status === 'published' ? 'selected' : '' }}>Published</option>
                                <option value="unpublished" {{ $partner->status === 'unpublished' ? 'selected' : '' }}>Unpublished</option>
                            </select>
                        </div>
                        @if($partner->logo_path)
                        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; padding-bottom: 10px;">
                            <input type="checkbox" name="remove_logo" value="1">
                            <span style="font-weight: 500; color: #dc2626;">Remove uploaded logo</span>
                        </label>
                        @endif
                        <button type="submit" class="btn btn-primary btn-sm">Save</button>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="toggleEdit({{ $partner->id }})">Cancel</button>
                    </form>
                </td>
            </tr>
            @empty
            <tr><td colspan="5"><div class="empty-state">No partners yet. Add one above.</div></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection

@push('scripts')
<script>
function toggleEdit(id) {
    const row = document.getElementById('edit-' + id);
    row.style.display = row.style.display === 'none' ? 'table-row' : 'none';
}
</script>
@endpush
