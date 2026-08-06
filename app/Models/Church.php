<?php

namespace App\Models;

use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Church extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'senior_pastor_id',
        // Legacy imported text remains review-only until the backfill is complete.
        'pastor',
        'address_street',
        'address_city',
        'address_state',
        'address_zip',
        'phone',
        'email',
        'website',
        'has_christian_school',
    ];

    protected static function booted(): void
    {
        static::creating(function (Church $church): void {
            $church->public_uuid ??= (string) Str::uuid();
        });

        static::updating(function (Church $church): void {
            if ($church->getOriginal('public_uuid')) {
                $church->public_uuid = $church->getOriginal('public_uuid');
            }
        });

        static::saving(function (Church $church): void {
            $church->search_text = static::makeSearchText($church);
        });
    }

    public static function makeSearchText(self $church): string
    {
        $city = trim((string) $church->address_city);
        $state = trim((string) $church->address_state);
        $location = collect([$city, $state])->filter()->join(' ');
        $locationWithComma = collect([$city, $state])->filter()->join(', ');

        return collect([
            $church->name,
            $church->pastor,
            $church->address_street,
            $city,
            $state,
            $location,
            $locationWithComma,
            $church->address_zip,
            $church->email,
            $church->phone,
            PhoneNumber::normalizeUs($church->phone),
            $church->website,
        ])
            ->filter(fn ($value) => filled($value))
            ->map(fn ($value) => mb_strtolower((string) $value))
            ->implode(' ');
    }

    public function scopeSearch(Builder $query, string $search): Builder
    {
        $search = trim(preg_replace('/\s+/', ' ', $search) ?? '');

        if ($search === '') {
            return $query;
        }

        if (preg_match('/^(.+?),\s*([A-Za-z]{2})$/', $search, $matches)) {
            $cityTokens = static::searchTokens($matches[1]);
            $state = strtoupper($matches[2]);

            return $query->where(function (Builder $query) use ($cityTokens, $state): void {
                foreach ($cityTokens as $token) {
                    $query->where('address_city', 'like', '%'.$token.'%');
                }

                $query->where('address_state', $state);
            });
        }

        $tokens = static::searchTokens($search);

        if ($tokens === []) {
            return $query;
        }

        $state = null;
        $lastToken = end($tokens);

        if (is_string($lastToken) && preg_match('/^[a-z]{2}$/', $lastToken)) {
            $state = strtoupper($lastToken);
            array_pop($tokens);
        }

        $phoneTerm = PhoneNumber::normalizeUs($search);

        return $query->where(function (Builder $query) use ($tokens, $state, $phoneTerm): void {
            if ($state) {
                $query->where('address_state', $state);
            }

            $query->where(function (Builder $matchesQuery) use ($tokens, $phoneTerm, $state): void {
                $matchesQuery->where(function (Builder $textQuery) use ($tokens): void {
                    static::applySearchTextTerms($textQuery, $tokens);
                })->orWhereHas('seniorPastor', function (Builder $personQuery) use ($tokens): void {
                    $personQuery->where(function (Builder $nameQuery) use ($tokens): void {
                        foreach ($tokens as $token) {
                            $like = '%'.$token.'%';

                            $nameQuery->where(function (Builder $termQuery) use ($like): void {
                                $termQuery
                                    ->where('first_name', 'like', $like)
                                    ->orWhere('last_name', 'like', $like)
                                    ->orWhere('email', 'like', $like)
                                    ->orWhere('phone', 'like', $like);
                            });
                        }
                    });
                });

                if ($phoneTerm && ! $state && count($tokens) <= 1) {
                    $matchesQuery->orWhere('phone', 'like', '%'.$phoneTerm.'%');
                }
            });
        });
    }

    protected static function searchTokens(string $search): array
    {
        return collect(preg_split('/[^\pL\pN]+/u', mb_strtolower($search)) ?: [])
            ->map(fn (string $token) => trim($token))
            ->filter(fn (string $token) => $token !== '')
            ->values()
            ->all();
    }

    protected static function applySearchTextTerms(Builder $query, array $tokens): void
    {
        if ($tokens === []) {
            return;
        }

        $longTokens = array_values(array_filter($tokens, fn (string $token) => mb_strlen($token) >= 3));
        $shortTokens = array_values(array_diff($tokens, $longTokens));

        if ($longTokens !== [] && in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $query->whereRaw(
                'MATCH(search_text) AGAINST (? IN BOOLEAN MODE)',
                [collect($longTokens)->map(fn (string $token) => '+'.$token.'*')->implode(' ')]
            );
        } else {
            foreach ($longTokens as $token) {
                $query->where('search_text', 'like', '%'.$token.'%');
            }
        }

        foreach ($shortTokens as $token) {
            $query->where('search_text', 'like', '%'.$token.'%');
        }
    }

    protected function casts(): array
    {
        return [
            'has_christian_school' => 'boolean',
        ];
    }

    public function setPhoneAttribute(?string $value): void
    {
        $this->attributes['phone'] = PhoneNumber::normalize($value, PhoneNumber::isInternational($value));
    }

    public function getFormattedPhoneAttribute(): ?string
    {
        return PhoneNumber::format($this->phone);
    }

    public function homePeople(): HasMany
    {
        return $this->hasMany(Person::class, 'home_church_id');
    }

    public function seniorPastor(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'senior_pastor_id');
    }

    public function recruitedPeople(): HasManyThrough
    {
        return $this->hasManyThrough(
            Person::class,
            RecruitingProfile::class,
            'recruited_church_id',
            'id',
            'id',
            'person_id'
        );
    }

    public function affiliations(): HasMany
    {
        return $this->hasMany(ChurchAffiliation::class);
    }

    public function externalReferences(): MorphMany
    {
        return $this->morphMany(ExternalReference::class, 'referencable');
    }

    public function dataQualityReviews(): HasMany
    {
        return $this->hasMany(ChurchDataQualityReview::class);
    }

    public function activityTargets(): MorphMany
    {
        return $this->morphMany(ActivityTarget::class, 'target');
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(Note::class, 'notable');
    }

    public function eventAttendances(): HasMany
    {
        return $this->hasMany(EventAttendance::class);
    }

    public function eventAttendanceStatusEvents(): HasMany
    {
        return $this->hasMany(EventAttendanceStatusEvent::class);
    }

    protected function displayName(): Attribute
    {
        return Attribute::make(
            get: function () {
                $location = collect([$this->address_city, $this->address_state])->filter()->join(', ');

                return $location ? "{$this->name} ({$location})" : $this->name;
            },
        );
    }

    protected function shortenedName(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->withLocation($this->shortenChurchName($this->name)),
        );
    }

    protected function abbreviation(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->withLocation($this->churchInitials($this->name)),
        );
    }

    protected function withLocation(?string $name): ?string
    {
        $location = collect([$this->address_city, $this->address_state])->filter()->join(', ');

        return $location ? "{$name} ({$location})" : $name;
    }

    protected function shortenChurchName(?string $name): ?string
    {
        if (! $name) {
            return $name;
        }

        return preg_replace([
            '/\bBaptist Church$/i',
            '/\bBaptist Temple$/i',
            '/\bBaptist Tabernacle$/i',
        ], [
            'BC',
            'BT',
            'BT',
        ], $name);
    }

    protected function churchInitials(?string $name): ?string
    {
        if (! $name) {
            return $name;
        }

        preg_match_all('/\b[A-Za-z]/', $name, $matches);

        return strtoupper(implode('', $matches[0]));
    }
}
