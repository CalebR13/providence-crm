<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class RepairImportedUnsubscribeFlagsAndSupporterTagsTest extends TestCase
{
    use RefreshDatabase;

    public function test_unsubscribe_flags_are_stored_once_encoded_lowercase_and_resolved(): void
    {
        Log::spy();
        // Raw `people.unsubscribe` column JSON => expected column JSON after the repair.
        $cases = [
            'double-encoded email' => ['"[\"Email\"]"', '["email"]'],
            'double-encoded option ids' => ['"[\"63\",\"64\"]"', '["email","mail"]'],
            'double-encoded mail' => ['"[\"Mail\"]"', '["mail"]'],
            'unrecognized wrapper' => ['"{\"value\":\"1\"}"', '"{\"value\":\"1\"}"'],
            'staff mixed case' => ['["Email","Newsletter"]', '["email","newsletter"]'],
            'already repaired' => ['["sms"]', '["sms"]'],
            'empty list' => ['[]', null],
            'no flags' => [null, null],
        ];

        $people = [];
        foreach ($cases as $label => [$stored]) {
            $people[$label] = Person::query()->create(['first_name' => 'Flag', 'last_name' => $label]);
            DB::table('people')->where('id', $people[$label]->id)->update(['unsubscribe' => $stored]);
        }

        $this->runRepair();
        $this->runRepair();

        foreach ($cases as $label => [, $expected]) {
            $this->assertSame($expected, DB::table('people')->where('id', $people[$label]->id)->value('unsubscribe'), $label);
        }

        $this->assertSame(['email', 'mail'], $people['double-encoded option ids']->refresh()->unsubscribe);
        Log::shouldHaveReceived('warning')
            ->twice()
            ->withArgs(fn (string $message, array $context) => $context === ['person_ids' => [$people['unrecognized wrapper']->id]]);
    }

    public function test_numeric_supporter_tags_move_to_the_intended_tags(): void
    {
        $nbbmSupporter = Tag::query()->create(['name' => 'NBBM Supporter', 'slug' => 'nbbm-supporter', 'type' => 'person']);
        $prime = Tag::query()->create(['name' => 'Prime', 'slug' => 'prime', 'type' => 'person']);
        $legacyNbbm = Tag::query()->create(['name' => '254', 'slug' => '254', 'type' => 'person', 'status' => 'inactive']);
        $legacyKrrc = Tag::query()->create(['name' => '316', 'slug' => '316', 'type' => 'person', 'status' => 'inactive']);

        $imported = $this->person('Imported');
        $manual = $this->person('Manual');
        $alreadyTagged = $this->person('Already');
        $krrc = $this->person('Krrc');

        $this->tag($legacyNbbm, $imported, 'pipedrive');
        $this->tag($prime, $imported, 'pipedrive');
        $this->tag($legacyNbbm, $manual, 'manual');
        $this->tag($legacyNbbm, $alreadyTagged, 'pipedrive');
        $this->tag($nbbmSupporter, $alreadyTagged, 'pipedrive');
        $this->tag($legacyKrrc, $krrc, 'pipedrive');

        $this->runRepair();
        $this->runRepair();

        $this->assertDatabaseMissing('tags', ['id' => $legacyNbbm->id]);
        $this->assertDatabaseMissing('tags', ['id' => $legacyKrrc->id]);
        $krrcSupporter = Tag::query()->where('slug', 'krrc-supporter')->firstOrFail();
        $this->assertSame(['KRRC Supporter', 'person', 'active'], [$krrcSupporter->name, $krrcSupporter->type, $krrcSupporter->status]);

        $this->assertSame(['NBBM Supporter' => 'pipedrive', 'Prime' => 'pipedrive'], $this->tagSources($imported));
        $this->assertSame(['NBBM Supporter' => 'manual'], $this->tagSources($manual));
        $this->assertSame(['NBBM Supporter' => 'pipedrive'], $this->tagSources($alreadyTagged));
        $this->assertSame(['KRRC Supporter' => 'pipedrive'], $this->tagSources($krrc));
    }

    private function runRepair(): void
    {
        $migration = include database_path('migrations/2026_11_11_000000_repair_imported_unsubscribe_flags_and_supporter_tags.php');
        $migration->up();
    }

    private function person(string $lastName): Person
    {
        return Person::query()->create(['first_name' => 'Supporter', 'last_name' => $lastName]);
    }

    private function tag(Tag $tag, Person $person, string $source): void
    {
        DB::table('taggables')->insert([
            'tag_id' => $tag->id,
            'taggable_type' => Person::class,
            'taggable_id' => $person->id,
            'source' => $source,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function tagSources(Person $person): array
    {
        return DB::table('taggables')
            ->join('tags', 'tags.id', '=', 'taggables.tag_id')
            ->where('taggable_type', Person::class)
            ->where('taggable_id', $person->id)
            ->orderBy('tags.name')
            ->pluck('taggables.source', 'tags.name')
            ->all();
    }
}
