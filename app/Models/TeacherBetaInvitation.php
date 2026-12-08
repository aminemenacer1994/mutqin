<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherBetaInvitation extends Model
{
    protected $fillable = [
        'email',
        'name',
        'user_id',
        'invited_by_user_id',
        'group_id',
        'accepted_at',
        'revoked_at',
        'suspended_at',
        'access_expires_at',
        'invite_token_hash',
        'invite_token_expires_at',
        'ai_daily_limit',
    ];

    protected function casts(): array
    {
        return [
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
            'suspended_at' => 'datetime',
            'access_expires_at' => 'datetime',
            'invite_token_expires_at' => 'datetime',
            'ai_daily_limit' => 'integer',
        ];
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null && ! $this->isRevoked();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_user_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(TeacherBetaGroup::class, 'group_id');
    }
}
