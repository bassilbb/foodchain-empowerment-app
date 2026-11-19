<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'password',
        'current_tier_id',
        'wallet_balance',
        'loyalty_points_balance',
        'membership_expires_at',
        'is_active',
        'address',
        'city',
        'state',
        'country',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'membership_expires_at' => 'date',
        'last_login_at' => 'datetime',
        'is_active' => 'boolean',
        'wallet_balance' => 'decimal:2',
        'loyalty_points_balance' => 'integer',
        'password' => 'hashed',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($user) {
            if (empty($user->referral_code)) {
                $user->referral_code = self::generateUniqueReferralCode();
            }
        });
    }

    /** The users table still requires a unique referral code. */
    public static function generateUniqueReferralCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (self::where('referral_code', $code)->exists());

        return $code;
    }

    public function currentTier()
    {
        return $this->belongsTo(MembershipTier::class, 'current_tier_id');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function manualPayments()
    {
        return $this->hasMany(ManualPayment::class);
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }

    // Marketplace relationships
    public function marketplaceVendor()
    {
        return $this->hasOne(\App\Models\Marketplace\Vendor::class, 'user_id');
    }

    public function cartItems()
    {
        return $this->hasMany(\App\Models\Marketplace\CartItem::class, 'user_id');
    }

    public function marketplaceOrders()
    {
        return $this->hasMany(\App\Models\Marketplace\Order::class, 'user_id');
    }

    public function savedProducts()
    {
        return $this->hasMany(\App\Models\Marketplace\SavedProduct::class, 'user_id');
    }

    /** Saved delivery addresses for the marketplace checkout. */
    public function addresses()
    {
        return $this->hasMany(\App\Models\UserAddress::class, 'user_id');
    }

    /** The address checkout should preselect. */
    public function defaultAddress()
    {
        return $this->hasOne(\App\Models\UserAddress::class, 'user_id')
            ->where('is_default', true);
    }

    public function marketplaceWalletTransactions()
    {
        return $this->hasMany(\App\Models\Marketplace\WalletTransaction::class, 'user_id');
    }

    public function loyaltyPoints()
    {
        return $this->hasMany(\App\Models\Marketplace\LoyaltyPoint::class, 'user_id');
    }

    public function recentProductViews()
    {
        return $this->hasMany(\App\Models\Marketplace\RecentView::class, 'user_id');
    }

    public function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeInactive($query)
    {
        return $query->where('is_active', false);
    }

    public function isMembershipActive(): bool
    {
        return ! $this->membership_expires_at || $this->membership_expires_at->isFuture();
    }

    public function hasActiveMembership(): bool
    {
        return $this->isMembershipActive();
    }

    public function updateLastLogin(): void
    {
        $this->update(['last_login_at' => now()]);
    }

    // Wallet Helpers
    public function hasSufficientWalletBalance(float $amount): bool
    {
        return $this->wallet_balance >= $amount;
    }

    public function deductFromWallet(float $amount, ?string $description = null): bool
    {
        if (! $this->hasSufficientWalletBalance($amount)) {
            return false;
        }

        $this->decrement('wallet_balance', $amount);

        return true;
    }

    public function addToWallet(float $amount): void
    {
        $this->increment('wallet_balance', $amount);
    }
}
