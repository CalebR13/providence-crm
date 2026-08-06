<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('people', 'public_uuid')) {
            Schema::table('people', function (Blueprint $table): void {
                $table->uuid('public_uuid')->nullable()->unique()->after('id');
            });
        }

        if (! Schema::hasColumn('churches', 'public_uuid')) {
            Schema::table('churches', function (Blueprint $table): void {
                $table->uuid('public_uuid')->nullable()->unique()->after('id');
            });
        }

        DB::table('people')->whereNull('public_uuid')->orderBy('id')->eachById(function (object $person): void {
            DB::table('people')->where('id', $person->id)->update(['public_uuid' => (string) Str::uuid()]);
        });

        DB::table('churches')->whereNull('public_uuid')->orderBy('id')->eachById(function (object $church): void {
            DB::table('churches')->where('id', $church->id)->update(['public_uuid' => (string) Str::uuid()]);
        });

        if (! Schema::hasColumn('person_merges', 'duplicate_public_uuid')) {
            Schema::table('person_merges', function (Blueprint $table): void {
                $table->uuid('duplicate_public_uuid')->nullable()->unique()->after('duplicate_person_id');
            });
        }

        if (! Schema::hasColumn('person_merges', 'survivor_public_uuid')) {
            Schema::table('person_merges', function (Blueprint $table): void {
                $table->uuid('survivor_public_uuid')->nullable()->index()->after('duplicate_public_uuid');
            });
        }

        if (! Schema::hasColumn('person_merges', 'duplicate_was_academic')) {
            Schema::table('person_merges', function (Blueprint $table): void {
                $table->boolean('duplicate_was_academic')->default(false)->index()->after('survivor_public_uuid');
            });
        }

        $peoplePublicUuids = DB::table('people')->pluck('public_uuid', 'id');
        $merges = DB::table('person_merges')->orderBy('id')->get();
        $duplicatePublicUuids = [];

        foreach ($merges as $merge) {
            $duplicateSnapshot = json_decode((string) $merge->duplicate_snapshot, true) ?: [];
            $snapshotPublicUuid = data_get($duplicateSnapshot, 'attributes.public_uuid');
            $duplicatePublicUuid = is_string($snapshotPublicUuid) && Str::isUuid($snapshotPublicUuid)
                ? $snapshotPublicUuid
                : (string) Str::uuid();
            $duplicatePublicUuids[(int) $merge->duplicate_person_id] = $duplicatePublicUuid;

            $relatedSummary = json_decode((string) $merge->related_summary, true) ?: [];
            $profileSummaries = data_get($duplicateSnapshot, 'profile_summaries', []);
            $duplicateWasAcademic = (int) data_get($relatedSummary, 'academic_profiles', 0) > 0
                || (int) data_get($relatedSummary, 'academic_profiles_merged', 0) > 0
                || collect($profileSummaries)->contains(fn (mixed $summary) => data_get($summary, 'label') === 'Academic');

            DB::table('person_merges')->where('id', $merge->id)->update([
                'duplicate_public_uuid' => $duplicatePublicUuid,
                'duplicate_was_academic' => $duplicateWasAcademic,
            ]);
        }

        foreach ($merges as $merge) {
            $survivorPersonId = $merge->survivor_person_id
                ?: data_get($merge->survivor_snapshot ? json_decode((string) $merge->survivor_snapshot, true) : [], 'attributes.id');
            $survivorPublicUuid = $peoplePublicUuids[$survivorPersonId] ?? $duplicatePublicUuids[$survivorPersonId] ?? null;

            DB::table('person_merges')->where('id', $merge->id)->update([
                'survivor_public_uuid' => $survivorPublicUuid,
            ]);
        }

        $mergeTargets = DB::table('person_merges')->pluck('survivor_public_uuid', 'duplicate_public_uuid');
        foreach ($mergeTargets as $duplicatePublicUuid => $survivorPublicUuid) {
            $visited = [];
            while ($survivorPublicUuid && isset($mergeTargets[$survivorPublicUuid]) && ! isset($visited[$survivorPublicUuid])) {
                $visited[$survivorPublicUuid] = true;
                $survivorPublicUuid = $mergeTargets[$survivorPublicUuid];
            }

            DB::table('person_merges')->where('duplicate_public_uuid', $duplicatePublicUuid)->update([
                'survivor_public_uuid' => $survivorPublicUuid,
            ]);
        }

        if (! Schema::hasTable('integration_credentials')) {
            Schema::create('integration_credentials', function (Blueprint $table): void {
                $table->id();
                $table->uuid('public_uuid')->unique();
                $table->string('name');
                $table->char('token_hash', 64);
                $table->json('scopes');
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('integration_idempotency_keys')) {
            Schema::create('integration_idempotency_keys', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('integration_credential_id')->constrained('integration_credentials')->cascadeOnDelete();
                $table->string('operation');
                $table->char('key_hash', 64);
                $table->char('request_hash', 64);
                $table->unsignedSmallInteger('response_status');
                $table->json('response_body');
                $table->timestamps();

                $table->unique(
                    ['integration_credential_id', 'operation', 'key_hash'],
                    'integration_idempotency_credential_operation_key_unique'
                );
            });
        }

        if (! Schema::hasTable('integration_api_audits')) {
            Schema::create('integration_api_audits', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('integration_credential_id')->nullable()->constrained('integration_credentials')->nullOnDelete();
                $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
                $table->uuid('person_public_uuid')->nullable()->index();
                $table->string('request_id', 128)->index();
                $table->string('action')->index();
                $table->string('before_revision', 80)->nullable();
                $table->string('after_revision', 80)->nullable();
                $table->json('changes')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_api_audits');
        Schema::dropIfExists('integration_idempotency_keys');
        Schema::dropIfExists('integration_credentials');

        if (Schema::hasColumn('person_merges', 'duplicate_public_uuid')) {
            Schema::table('person_merges', function (Blueprint $table): void {
                $table->dropUnique(['duplicate_public_uuid']);
                $table->dropIndex(['survivor_public_uuid']);
                $table->dropIndex(['duplicate_was_academic']);
                $table->dropColumn(['duplicate_public_uuid', 'survivor_public_uuid', 'duplicate_was_academic']);
            });
        }

        // Public UUIDs may predate this integration and remain stable identities after rollback.
    }
};
