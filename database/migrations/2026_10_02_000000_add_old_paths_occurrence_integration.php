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
        if (! Schema::hasColumn('events', 'public_uuid')) {
            Schema::table('events', function (Blueprint $table): void {
                $table->uuid('public_uuid')->nullable()->unique()->after('id');
            });
        }

        if (! Schema::hasColumn('event_years', 'public_uuid')) {
            Schema::table('event_years', function (Blueprint $table): void {
                $table->uuid('public_uuid')->nullable()->unique()->after('id');
            });
        }

        if (! Schema::hasColumn('event_years', 'revision')) {
            Schema::table('event_years', function (Blueprint $table): void {
                $table->unsignedInteger('revision')->default(1)->after('public_uuid');
            });
        }

        if (! Schema::hasColumn('event_years', 'old_paths_exposed')) {
            Schema::table('event_years', function (Blueprint $table): void {
                $table->boolean('old_paths_exposed')->default(false)->index()->after('revision');
            });
        }

        DB::table('events')->whereNull('public_uuid')->orderBy('id')->eachById(function (object $event): void {
            DB::table('events')->where('id', $event->id)->update(['public_uuid' => (string) Str::uuid()]);
        });

        DB::table('event_years')->whereNull('public_uuid')->orderBy('id')->eachById(function (object $eventYear): void {
            DB::table('event_years')->where('id', $eventYear->id)->update(['public_uuid' => (string) Str::uuid()]);
        });

        Schema::table('integration_api_audits', function (Blueprint $table): void {
            $table->string('scope')->nullable()->index()->after('action');
            $table->json('occurrence_public_uuids')->nullable()->after('scope');
            $table->json('resource_public_uuids')->nullable()->after('occurrence_public_uuids');
        });
    }

    public function down(): void
    {
        // Integration identities, revisions, exposure decisions, and audits are durable records.
    }
};
