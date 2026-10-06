<?php

namespace App\Services;

use App\Models\Person;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;

class ProfileMutationService
{
    public const FIELDS = ['first_name', 'last_name', 'email', 'phone', 'biography'];

    public function normalize(string $field, mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return match ($field) {
            'email' => $value === '' ? null : mb_strtolower($value),
            'phone' => PhoneNumber::normalizeForStorage($value),
            'biography' => $value === '' ? null : $value,
            default => $value,
        };
    }

    public function current(Person $person, string $field): ?string
    {
        $value = $field === 'biography' ? $person->guestSpeakerProfile?->bio : $person->{$field};

        return $this->normalize($field, $value);
    }

    public function apply(Person $person, string $field, ?string $value): int
    {
        $value = $this->normalize($field, $value);
        if ($field === 'biography') {
            DB::table('guest_speaker_profiles')->updateOrInsert(
                ['person_id' => $person->id],
                ['bio' => $value, 'updated_at' => now(), 'created_at' => $person->guestSpeakerProfile?->created_at ?? now()],
            );
            $person->forceFill(['profile_revision' => $person->profile_revision + 1])->saveQuietly();
        } else {
            $person->forceFill([
                $field => $value,
                'profile_revision' => $person->profile_revision + 1,
            ])->save();
        }

        return (int) $person->profile_revision;
    }
}
