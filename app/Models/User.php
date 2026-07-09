<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'first_name', 'last_name', 'email', 'password', 'disabled_at', 'mail_from_name', 'mail_from_address'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'disabled_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    public function recruitingProfiles(): HasMany
    {
        return $this->hasMany(RecruitingProfile::class, 'recruiter_id');
    }

    public function pendingInvitation(): HasOne
    {
        return $this->hasOne(UserInvitation::class)->whereNull('accepted_at')->latestOfMany();
    }

    public function hasPendingSetup(): bool
    {
        return $this->pendingInvitation !== null;
    }

    public function syncNameFromParts(): void
    {
        $this->name = trim($this->first_name.' '.$this->last_name);
    }

    public function mailFromName(): string
    {
        return $this->mail_from_name ?: config('mail.from.name');
    }

    public function mailFromAddress(): string
    {
        return $this->mail_from_address ?: config('mail.from.address');
    }
}
