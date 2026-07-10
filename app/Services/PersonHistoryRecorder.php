<?php

namespace App\Services;

use App\Models\Person;
use App\Models\PersonChangeEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class PersonHistoryRecorder
{
    public function __construct(private readonly PersonActivityProjection $projection) {}

    public function record(
        Person $person,
        string $eventType,
        string $summary,
        ?string $field = null,
        mixed $oldValue = null,
        mixed $newValue = null,
        ?Model $subject = null,
        ?User $user = null,
        ?string $source = 'manual',
        array $metadata = [],
        Carbon|string|null $occurredAt = null,
    ): PersonChangeEvent {
        $event = PersonChangeEvent::create([
            'person_id' => $person->id,
            'event_type' => $eventType,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'field' => $field,
            'old_value' => $field ? ['value' => $oldValue] : null,
            'new_value' => $field ? ['value' => $newValue] : null,
            'summary' => $summary,
            'occurred_at' => $occurredAt ?: now(),
            'created_by' => $user?->id,
            'source' => $source,
            'metadata' => $metadata ?: null,
        ]);

        $this->projection->touchForChange($event);

        return $event;
    }

    public function recordIfChanged(
        Person $person,
        string $eventType,
        string $field,
        mixed $oldValue,
        mixed $newValue,
        string $label,
        ?Model $subject = null,
        ?User $user = null,
        ?string $source = 'manual',
        array $metadata = [],
    ): ?PersonChangeEvent {
        if ($this->valuesEqual($oldValue, $newValue)) {
            return null;
        }

        return $this->record(
            person: $person,
            eventType: $eventType,
            summary: $label.' changed from '.$this->displayValue($oldValue).' to '.$this->displayValue($newValue).'.',
            field: $field,
            oldValue: $oldValue,
            newValue: $newValue,
            subject: $subject,
            user: $user,
            source: $source,
            metadata: $metadata,
        );
    }

    private function valuesEqual(mixed $oldValue, mixed $newValue): bool
    {
        return json_encode($oldValue) === json_encode($newValue);
    }

    private function displayValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'blank';
        }

        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }

        if (is_array($value)) {
            return collect($value)->filter()->join(', ') ?: 'blank';
        }

        return (string) $value;
    }
}
