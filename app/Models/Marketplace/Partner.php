<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Partner extends Model
{
    protected $table = 'marketplace_partners';

    protected $fillable = [
        'name', 'logo_path', 'logo_url', 'website_url', 'description', 'sort_order', 'is_active', 'status',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'status' => 'string',
    ];

    /**
     * Scope a query to only include published partners.
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    /**
     * Resolve the best available logo: an uploaded file first, then an
     * external URL. Returns null when the partner has no logo at all.
     */
    public function logoSrc(): ?string
    {
        if ($this->logo_path) {
            if (str_starts_with($this->logo_path, 'assets/')) {
                return asset($this->logo_path);
            }
            return url('serve-logo/'.ltrim($this->logo_path, '/'));
        }

        if ($this->logo_url) {
            if (str_starts_with($this->logo_url, 'assets/')) {
                return asset($this->logo_url);
            }
            return $this->logo_url;
        }

        return null;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }
}
