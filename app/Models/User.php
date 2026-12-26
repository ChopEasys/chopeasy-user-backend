<?php

namespace App\Models;

use App\Notifications\ResetPassword;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Tymon\JWTAuth\Contracts\JWTSubject;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;

class User extends Authenticatable implements JWTSubject
{
    use Notifiable, SoftDeletes;

    protected $fillable = [
        'fullname',
        'middlename',
        'guardianname',
        'username',
        'main_wallet',
        'food_wallet',
        'phoneno',
        'address',
        'landmark',
        'lga',
        'state',
        'country',
        'user_type',
        'email',
        'gender',
        'image',
        'cover_photo',
        'date_of_birth',
        'last_login',
        'email_verified_at',
        'fcm_token',
        'ip_address',
        'continent',
        'is_verified',
        'is_active',
        'can_login',
        'two_fa',
        'password',
        'otp_expires_at',
        'email_otp',
        'main_wallet',
        'food_wallet',
        'store_name',
        'store_image',
        'opening_time',
        'closing_time',
        'cac_certificate',
        'longitude',
        'latitude',
        'vehicle',
        'referred_by_agent_id',
        'onboarding_completed',
        'is_delivery_agent',
        'delivery_agent_application_status',
        'delivery_agent_tier',
        'ambassador_badge_tier',
        'ambassador_promoted_at',
        'ambassador_territory_id',
    ];

    protected $hidden = ['password', 'remember_token', 'email_otp'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'date_of_birth' => 'date',
        'is_verified' => 'boolean',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'can_login' => 'boolean',
        'onboarding_completed' => 'boolean',
        'two_fa' => 'boolean',
        'is_delivery_agent' => 'boolean',
        'ambassador_promoted_at' => 'datetime',
    ];

    // public function sendPasswordResetNotification($token)
    // {
    //     $this->notify(new ResetPassword($this, $token));
    // }

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [];
    }

    public function shippingAddresses()
    {
        return $this->hasMany(ShippingAddress::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function vendorProducts()
{
    return $this->hasMany(VendorProductItem::class, 'vendor_id');
}

public function reviews()
{
    return $this->hasMany(ProductReview::class, 'user_id');
}

public function agentBankDetails()
{
    return $this->hasOne(AgentBankDetail::class)->latestOfMany();
}

public function vendorBankDetails()
{
    return $this->hasOne(VendorBankDetail::class);
}

public function riderBankDetails()
{
    return $this->hasOne(RiderBankDetail::class);
}

public function referredByAgent()
{
    return $this->belongsTo(User::class, 'referred_by_agent_id');
}

public function referredCustomers()
{
    return $this->hasMany(User::class, 'referred_by_agent_id');
}

public function agentEarnings()
{
    return $this->hasMany(AgentEarning::class, 'agent_id');
}

public function agentWithdrawals()
{
    return $this->hasMany(AgentWithdrawal::class, 'agent_id');
}

public function agentOrders()
{
    return $this->hasMany(Order::class, 'agent_id');
}

public function vendorPayouts()
{
    return $this->hasMany(VendorPayout::class, 'vendor_id');
}

public function pushSubscriptions()
{
    return $this->hasMany(PushSubscription::class);
}

public function riderPayouts()
{
    return $this->hasMany(RiderPayout::class, 'rider_id');
}

public function isStoreOpen()
{
    if (!$this->opening_time || !$this->closing_time) {
        return true; // If no hours set, assume always open
    }

    $now = now();
    $currentTime = $now->format('H:i:s');
    $openingTime = $this->opening_time;
    $closingTime = $this->closing_time;

    return $currentTime >= $openingTime && $currentTime <= $closingTime;
}

/**
 * Get the admin roles assigned to this user via the admin_role pivot table.
 */
public function adminRoles()
{
    return $this->belongsToMany(Role::class, 'admin_role')
        ->withPivot('assigned_by', 'created_at');
}

/**
 * Get the effective permissions for this user as an array of permission name strings.
 * Collects all permissions from all assigned admin roles.
 */
public function getEffectivePermissions(): array
{
    return $this->adminRoles()
        ->with('permissions')
        ->get()
        ->pluck('permissions')
        ->flatten()
        ->pluck('name')
        ->unique()
        ->values()
        ->toArray();
}

/**
 * Check if this user is a super admin.
 */
public function isSuperAdmin(): bool
{
    return $this->user_type === 'super_admin';
}

/**
 * Get the ambassador territory assigned to this user.
 */
public function ambassadorTerritory()
{
    return $this->belongsTo(AmbassadorTerritory::class, 'ambassador_territory_id');
}

/**
 * Get all territory assignments for this ambassador.
 */
public function territoryAssignments()
{
    return $this->hasMany(AmbassadorTerritoryAssignment::class, 'ambassador_id');
}

/**
 * Get all ambassador promotion requests for this agent.
 */
public function ambassadorPromotionRequests()
{
    return $this->hasMany(AmbassadorPromotionRequest::class, 'agent_id');
}

/**
 * Get all annual rewards for this ambassador.
 */
public function ambassadorRewards()
{
    return $this->hasMany(AmbassadorAnnualReward::class, 'ambassador_id');
}

/**
 * Get the effective tier (highest of badge tier, delivery_tier, and delivery_agent_tier).
 */
public function getEffectiveTierAttribute()
{
    $badgeTier = (int) ($this->ambassador_badge_tier ?? 0);
    $deliveryTier = (int) ($this->delivery_tier ?? 1);

    // Also consider the legacy delivery_agent_tier string field (format: "tier_1", "tier_2", etc.)
    $agentTier = 0;
    if ($this->delivery_agent_tier) {
        preg_match('/tier_(\d+)/', $this->delivery_agent_tier, $matches);
        $agentTier = (int) ($matches[1] ?? 0);
    }

    return max($badgeTier, $deliveryTier, $agentTier);
}
}
