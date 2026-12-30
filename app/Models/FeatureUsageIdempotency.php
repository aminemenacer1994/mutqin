<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeatureUsageIdempotency extends Model
{
    protected $table = 'feature_usage_idempotency';

    protected $fillable = [
        'user_id',
        'feature',
        'idempotency_key',
        'period_on',
    ];

    protected function casts(): array
    {
        return [
            'period_on' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
