<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class AccessGrant extends Model
{
    public const SOURCE_PAID = 'paid';

    public const SOURCE_LIFETIME = 'lifetime';

    public const SOURCE_TRIAL = 'trial';

    public const SOURCE_COMPLIMENTARY = 'complimentary';

    public const SOURCE_BETA = 'beta';

    protected $fillable = [
        'owner_user_id',
        'scope',
        'source',
        'plan',
        'starts_at',
        'ends_at',
        'billing_record_id',
        'clock',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function billingRecord(): BelongsTo
    {
        return $this->belongsTo(BillingRecord::class);
    }

    public function isActive(?Carbon $now = null): bool
    {
        $now ??= now();
        if ($this->starts_at instanceof Carbon && $this->starts_at->isFuture()) {
            return false;
        }
        if ($this->ends_at instanceof Carbon && ! $this->ends_at->isFuture()) {
            return false;
        }

        return in_array($this->plan, ['premium', 'premium_plus'], true);
    }
}
