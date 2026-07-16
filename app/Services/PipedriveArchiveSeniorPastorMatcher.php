<?php

namespace App\Services;

use App\Models\Church;
use App\Models\ExternalReference;
use App\Models\Person;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use RuntimeException;

class PipedriveArchiveSeniorPastorMatcher
{
    public function analyze(string $archivePath): Collection
    {
        if (! is_dir($archivePath)) {
            throw new InvalidArgumentException('Archive directory not found: '.$archivePath);
        }

        $pastorFieldKey = $this->pastorFieldKey($archivePath);
        $sourceRows = collect($this->readJsonLines($archivePath.'/records/organizations.jsonl'))
            ->map(function (array $organization) use ($pastorFieldKey): ?array {
                $pastorValue = $organization[$pastorFieldKey] ?? null;
                $sourcePersonId = $this->sourcePersonId($pastorValue);

                if (! $sourcePersonId || ! ($organization['id'] ?? null)) {
                    return null;
                }

                return [
                    'source_organization_id' => (string) $organization['id'],
                    'source_organization_name' => $organization['name'] ?? null,
                    'source_person_id' => (string) $sourcePersonId,
                    'source_pastor_name' => is_array($pastorValue) ? ($pastorValue['name'] ?? null) : null,
                ];
            })
            ->filter()
            ->values();

        $organizationIds = $sourceRows->pluck('source_organization_id')->unique()->values()->all();
        $personIds = $sourceRows->pluck('source_person_id')->unique()->values()->all();

        $churchReferences = ExternalReference::query()
            ->where('source', 'pipedrive')
            ->where('referencable_type', Church::class)
            ->whereIn('external_id', $organizationIds)
            ->get(['external_id', 'referencable_id'])
            ->keyBy('external_id');
        $personReferences = ExternalReference::query()
            ->where('source', 'pipedrive')
            ->where('referencable_type', Person::class)
            ->whereIn('external_id', $personIds)
            ->get(['external_id', 'referencable_id'])
            ->keyBy('external_id');
        $churches = Church::query()
            ->whereKey($churchReferences->pluck('referencable_id')->unique())
            ->get(['id', 'name', 'pastor', 'address_city', 'address_state'])
            ->keyBy('id');
        $people = Person::query()
            ->whereKey($personReferences->pluck('referencable_id')->unique())
            ->get(['id', 'first_name', 'last_name', 'home_church_id'])
            ->keyBy('id');
        $assignedChurches = Church::query()
            ->whereIn('senior_pastor_id', $people->keys())
            ->pluck('id', 'senior_pastor_id');

        return $sourceRows->map(function (array $sourceRow) use ($churchReferences, $personReferences, $churches, $people, $assignedChurches): array {
            $churchReference = $churchReferences->get($sourceRow['source_organization_id']);
            $church = $churchReference ? $churches->get($churchReference->referencable_id) : null;
            $personReference = $personReferences->get($sourceRow['source_person_id']);
            $person = $personReference ? $people->get($personReference->referencable_id) : null;
            $churchId = $church?->id ? (int) $church->id : null;
            $personId = $person?->id ? (int) $person->id : null;
            $report = [
                'church_id' => $churchId,
                'church_name' => $church?->display_name ?: $sourceRow['source_organization_name'],
                'legacy_pastor_name' => $church?->pastor ?: $sourceRow['source_pastor_name'],
                'selected_person_id' => $personId,
                'candidate_person_ids' => $personId ? [$personId] : [],
                'match_reason' => null,
                'confidence' => 'none',
                'review_reason' => null,
                'source_organization_id' => $sourceRow['source_organization_id'],
                'source_person_id' => $sourceRow['source_person_id'],
                'source_pastor_name' => $sourceRow['source_pastor_name'],
            ];

            if (! $church) {
                $report['review_reason'] = 'pipedrive_organization_not_imported';

                return $report;
            }

            if (! $person) {
                $report['review_reason'] = 'pipedrive_person_not_imported';

                return $report;
            }

            if ((int) $person->home_church_id !== $churchId) {
                $report['review_reason'] = 'pipedrive_person_home_church_mismatch';

                return $report;
            }

            $assignedChurchId = $assignedChurches->get($personId);

            if ($assignedChurchId && (int) $assignedChurchId !== $churchId) {
                $report['review_reason'] = 'pipedrive_person_already_assigned';

                return $report;
            }

            $report['match_reason'] = 'pipedrive_external_person_id';
            $report['confidence'] = 'high';

            return $report;
        });
    }

    protected function pastorFieldKey(string $archivePath): string
    {
        $field = collect($this->readJsonLines($archivePath.'/metadata/organizationFields.jsonl'))
            ->first(fn (array $field): bool => strtolower((string) ($field['name'] ?? '')) === 'pastor');

        if (! $field || blank($field['key'] ?? null)) {
            throw new InvalidArgumentException('Pastor field not found in archive organization metadata.');
        }

        return (string) $field['key'];
    }

    protected function sourcePersonId(mixed $pastorValue): ?int
    {
        $value = is_array($pastorValue) ? ($pastorValue['value'] ?? null) : $pastorValue;

        return is_numeric($value) ? (int) $value : null;
    }

    protected function readJsonLines(string $path): array
    {
        if (! is_file($path)) {
            throw new InvalidArgumentException('Archive file not found: '.$path);
        }

        $handle = fopen($path, 'rb');

        if (! $handle) {
            throw new RuntimeException('Unable to open archive file: '.$path);
        }

        $rows = [];

        while (($line = fgets($handle)) !== false) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $decoded = json_decode($line, true);

            if (is_array($decoded)) {
                $rows[] = $decoded;
            }
        }

        fclose($handle);

        return $rows;
    }
}
