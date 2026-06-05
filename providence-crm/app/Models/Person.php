<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Person extends Model
{
    use HasFactory;

    public const ROLES = [
        'Pastor',
        'Associate Pastor',
        'Evangelist',
        'Missionary',
        'Spouse',
        'Leadership',
        'Staff',
        'Student',
        'Alumni',
        'Former Student',
        'Prospect',
        'Key Contact',
    ];

    public const RELATIONSHIP_STATUSES = [
        'prospect',
        'applicant',
        'current_student',
        'alumni',
        'former_student',
        'never_attended',
    ];

    public const COMPLETION_STATUSES = [
        'graduated',
        'walked',
        'withdrew',
        'transferred',
        'dismissed',
    ];

    public const RECRUITING_STATUSES = [
        'awareness',
        'engaged',
        'committed',
        'applied',
        'accepted',
        'enrolled',
        'not_interested',
        'declined',
    ];

    public const ORIGINS = [
        'mens_tour',
        'ladies_tour',
        'youth_conference',
        'kyte_river',
        'other_nw_events',
        'website',
        'phone_inquiry',
        'email_inquiry',
        'referral',
        'other',
    ];

    public const MAJORS_OF_INTEREST = [
        'Pastoral Theology',
        'Pastoral Assistant',
        'Missions',
        'Evangelism',
        'Church Music Education',
        'Elementary Education',
        'Secondary Education',
        'Graphic Design',
        'Secretarial',
        'General Studies',
        'One Year Bible Certificate',
    ];

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'church_id',
        'title',
        'gender',
        'birthday',
        'personal_address',
        'maiden_name',
        'spouse_name',
        'spouse_id',
        'hs_grad_year',
        'pbc_grad_year',
        'location',
        'relationship_status',
        'completion_status',
        'origin',
        'lead_type',
        'mailing_list',
        'interested_in_visiting',
        'interested_in_applying',
        'unsubscribe',
        'supporter',
        'bio',
        'potential_camps',
        'majors_of_interest',
        'card_photo_url',
        'lead_source',
        'submitted_by',
        'pipedrive_id',
        'nationality',
        'notes',
        'recruiting_status',
        'campus_visit',
    ];

    protected function casts(): array
    {
        return [
            'birthday' => 'date',
            'mailing_list' => 'boolean',
            'campus_visit' => 'boolean',
            'interested_in_visiting' => 'boolean',
            'interested_in_applying' => 'boolean',
            'unsubscribe' => 'array',
            'supporter' => 'array',
            'potential_camps' => 'array',
            'majors_of_interest' => 'array',
        ];
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    public function spouse(): BelongsTo
    {
        return $this->belongsTo(self::class, 'spouse_id');
    }

    public function personRoles(): HasMany
    {
        return $this->hasMany(PersonRole::class);
    }

    public function syncRoles(array $roles): void
    {
        $normalizedRoles = collect($roles)
            ->filter()
            ->map(fn (mixed $role) => trim((string) $role))
            ->intersect(self::ROLES)
            ->unique()
            ->values();

        $this->personRoles()->delete();

        if ($normalizedRoles->isEmpty()) {
            return;
        }

        $timestamp = now();

        $this->personRoles()->createMany(
            $normalizedRoles->map(fn (string $role) => [
                'role' => $role,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ])->all()
        );
    }

    protected function roles(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->relationLoaded('personRoles')
                ? $this->personRoles->pluck('role')->all()
                : $this->personRoles()->pluck('role')->all(),
        );
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}
