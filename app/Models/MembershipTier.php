<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MembershipTier extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'min_referrals',
        'annual_fee',
        'annual_fee_kobo',
        'food_package_value',
        'distribution_frequency',
        'benefits',
        'extended_benefits',
        'sort_order',
        'is_active',
        'instant_food_pack_price',
        'instant_food_pack_price_kobo',
        'community_min_members',
        'community_max_members',
        'free_food_pack_type',
        'has_delivery',
        'delivery_fee',
        'delivery_subsidy_percentage',
        'free_delivery',
        'target_audience',
        'community_category',
        'union_min_members',
        'union_equity_percentage',
        'union_loan_tenor_months',
        'union_repayment_frequency_weeks',
    ];

    protected $casts = [
        'min_referrals' => 'integer',
        'annual_fee' => 'decimal:2',
        'annual_fee_kobo' => 'decimal:2',
        'food_package_value' => 'decimal:2',
        'instant_food_pack_price' => 'decimal:2',
        'instant_food_pack_price_kobo' => 'decimal:2',
        'community_min_members' => 'integer',
        'community_max_members' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
        'benefits' => 'array',
        'extended_benefits' => 'array',
        'has_delivery' => 'boolean',
        'delivery_fee' => 'decimal:2',
        'delivery_subsidy_percentage' => 'decimal:2',
        'free_delivery' => 'boolean',
        'union_min_members' => 'integer',
        'union_equity_percentage' => 'decimal:2',
        'union_loan_tenor_months' => 'integer',
        'union_repayment_frequency_weeks' => 'integer',
    ];

    public function users()
    {
        return $this->hasMany(User::class, 'current_tier_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order', 'asc');
    }

    public function scopeBySlug($query, string $slug)
    {
        return $query->where('slug', $slug);
    }
}
