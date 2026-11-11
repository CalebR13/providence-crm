<?php

use App\Models\Person;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Pipedrive "Supporter" option IDs that the import stored as tag names when a
     * person had several supporters selected, mapped to the tags it intended.
     */
    private const SUPPORTER_TAGS = [
        '253' => 'PBC Supporter',
        '254' => 'NBBM Supporter',
        '316' => 'KRRC Supporter',
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $this->repairUnsubscribeFlags();
            $this->repairSupporterTags();
        });
    }

    public function down(): void
    {
        // The repaired values are the ones the import intended; the corrupted encoding is not restored.
    }

    /**
     * The import JSON-encoded unsubscribe flags twice and kept raw option IDs, so
     * rewrite each row as a singly encoded lowercase list such as ["email","mail"].
     */
    private function repairUnsubscribeFlags(): void
    {
        $leftForReview = [];

        DB::table('people')
            ->whereNotNull('unsubscribe')
            ->select(['id', 'unsubscribe'])
            ->orderBy('id')
            ->eachById(function (object $row) use (&$leftForReview): void {
                // The import wrapped a bare number as {"value": ...}; it is not a defined option.
                $decoded = $this->decodeFully($row->unsubscribe);
                if (is_array($decoded) && array_keys($decoded) === ['value']) {
                    $leftForReview[] = $row->id;

                    return;
                }

                $channels = (new Person)->setRawAttributes(['unsubscribe' => $row->unsubscribe])->unsubscribedChannels();
                $repaired = $channels === [] ? null : $channels;

                if (json_decode($row->unsubscribe, true) !== $repaired) {
                    DB::table('people')->where('id', $row->id)->update([
                        'unsubscribe' => $repaired === null ? null : json_encode($repaired),
                    ]);
                }
            });

        if ($leftForReview !== []) {
            Log::warning('Unrecognized imported unsubscribe flags were left for staff review.', [
                'person_ids' => $leftForReview,
            ]);
        }
    }

    private function decodeFully(string $value): mixed
    {
        $decoded = $value;

        for ($attempt = 0; is_string($decoded) && $attempt < 3; $attempt++) {
            $next = json_decode($decoded, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                break;
            }

            $decoded = $next;
        }

        return $decoded;
    }

    private function repairSupporterTags(): void
    {
        foreach (self::SUPPORTER_TAGS as $legacyName => $name) {
            $legacyTagId = DB::table('tags')->where('name', $legacyName)->value('id');

            if ($legacyTagId === null) {
                continue;
            }

            $tagId = $this->tagId($name);

            DB::table('taggables')
                ->where('tag_id', $legacyTagId)
                ->orderBy('id')
                ->eachById(function (object $taggable) use ($tagId): void {
                    $alreadyTagged = DB::table('taggables')
                        ->where('tag_id', $tagId)
                        ->where('taggable_type', $taggable->taggable_type)
                        ->where('taggable_id', $taggable->taggable_id)
                        ->exists();

                    if ($alreadyTagged) {
                        DB::table('taggables')->where('id', $taggable->id)->delete();

                        return;
                    }

                    DB::table('taggables')->where('id', $taggable->id)->update([
                        'tag_id' => $tagId,
                        'updated_at' => now(),
                    ]);
                });

            DB::table('tags')->where('id', $legacyTagId)->delete();
        }
    }

    private function tagId(string $name): int
    {
        $slug = Str::slug($name);
        $tagId = DB::table('tags')->where('slug', $slug)->value('id');

        if ($tagId !== null) {
            return (int) $tagId;
        }

        return (int) DB::table('tags')->insertGetId([
            'name' => $name,
            'slug' => $slug,
            'type' => 'person',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
