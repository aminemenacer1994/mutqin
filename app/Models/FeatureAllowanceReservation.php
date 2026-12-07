<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeatureAllowanceReservation extends Model
{
    public const STATUS_HELD = 'held';

    public const STATUS_SETTLED = 'settled';

    public const STATUS_RELEASED = 'released';

    protected $fillable = [
        'public_id',
        'user_id',
        'feature',
        'period_on',
        'status',
        'tracks_counter',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'period_on' => 'date',
            'tracks_counter' => 'boolean',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
