<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Partner;
use Illuminate\Http\Request;

class PartnerController extends Controller
{
    public function index()
    {
        $partners = Partner::ordered()->get();

        return view('admin.marketplace.partners', ['partners' => $partners]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $logoPath = $this->storeUploadedLogo($request);

        Partner::create([
            'name' => $data['name'],
            'logo_path' => $logoPath,
            'logo_url' => $logoPath ? null : ($data['logo_url'] ?? null),
            'website_url' => $data['website_url'] ?? null,
            'description' => $data['description'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active'),
            'status' => $data['status'] ?? 'draft',
        ]);

        return back()->with('success', 'Partner created.');
    }

    public function update(Request $request, Partner $partner)
    {
        $data = $this->validated($request);

        $logoPath = $partner->logo_path;

        if ($request->hasFile('logo')) {
            $this->deleteUploadedLogo($logoPath);
            $logoPath = $this->storeUploadedLogo($request);
        } elseif ($request->boolean('remove_logo')) {
            $this->deleteUploadedLogo($logoPath);
            $logoPath = null;
        } elseif (! empty($data['logo_url'])) {
            // Switching from an uploaded file to an external URL.
            $this->deleteUploadedLogo($logoPath);
            $logoPath = null;
        }

        $partner->update([
            'name' => $data['name'],
            'logo_path' => $logoPath,
            'logo_url' => $logoPath ? null : ($data['logo_url'] ?? null),
            'website_url' => $data['website_url'] ?? null,
            'description' => $data['description'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active'),
            'status' => $data['status'] ?? 'draft',
        ]);

        return back()->with('success', 'Partner updated.');
    }

    public function destroy(Partner $partner)
    {
        $this->deleteUploadedLogo($partner->logo_path);
        $partner->delete();

        return back()->with('success', 'Partner removed.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:150',
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,svg,webp|max:10240',
            'logo_url' => 'nullable|url|max:2048',
            'website_url' => 'nullable|url|max:2048',
            'description' => 'nullable|string|max:2000',
            'sort_order' => 'nullable|integer|min:0',
            'status' => 'nullable|in:draft,published,unpublished',
            'remove_logo' => 'nullable|boolean',
        ]);
    }

    private function storeUploadedLogo(Request $request): ?string
    {
        if (! $request->hasFile('logo')) {
            return null;
        }

        $file = $request->file('logo');
        $filename = 'partner_'.time().'_'.strtolower(bin2hex(random_bytes(4))).'.'.$file->getClientOriginalExtension();
        $directory = public_path('uploads/partners');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $file->move($directory, $filename);

        return 'partners/'.$filename;
    }

    private function deleteUploadedLogo(?string $logoPath): void
    {
        if (! $logoPath) {
            return;
        }

        $file = public_path('uploads/'.ltrim($logoPath, '/'));
        if (is_file($file)) {
            @unlink($file);
        }
    }
}
