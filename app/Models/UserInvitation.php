<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['user_id', 'email', 'name', 'token', 'token_hash', 'roles', 'permissions', 'segment_scopes', 'view_segment_scopes', 'invited_by', 'accepted_at', 'expires_at'])]
#[Hidden(['token', 'token_hash'])]
class UserInvitation extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'roles' => 'array',
            'permissions' => 'array',
            'segment_scopes' => 'array',
            'view_segment_scopes' => 'array',
            'accepted_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public static function generateToken(): string
    {
        return Str::random(64);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isUsable(): bool
    {
        return $this->accepted_at === null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
