<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BillingRecord extends Model
{
    protected $fillable = [
        'owner_user_id',
        'scope',
        'stripe_customer_id',
        'stripe_subscription_id',
        'stripe_price_id',
        'subscription_items',
        'purchased_plan',
        'purchased_plan_key',
        'status',
        'period_starts_at',
        'period_ends_at',
        'trial_starts_at',
        'trial_ends_at',
        'cancel_at_period_end',
        'cancel_at',
        'collection_paused',
        'grace_ends_at',
        'has_payment_method',
        'payment_action_required',
        'scheduled_plan',
        'scheduled_at',
        'sync_state',
        'state_at',
    ];

    protected function casts(): array
    {
        return [
            'subscription_items' => 'array',
            'period_starts_at' => 'datetime',
            'period_ends_at' => 'datetime',
            'trial_starts_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'cancel_at_period_end' => 'boolean',
            'cancel_at' => 'datetime',
            'collection_paused' => 'boolean',
            'grace_ends_at' => 'datetime',
            'has_payment_method' => 'boolean',
            'payment_action_required' => 'boolean',
            'scheduled_at' => 'datetime',
            'state_at' => 'integer',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function grants(): HasMany
    {
        return $this->hasMany(AccessGrant::class);
    }
}
