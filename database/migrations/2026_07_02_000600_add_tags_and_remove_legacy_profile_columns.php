<?php

use App\Models\Church;
use App\Models\Person;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('recruiting_profiles') && ! Schema::hasColumn('recruiting_profiles', 'profile_status')) {
            Schema::table('recruiting_profiles', function (Blueprint $table) {
                $table->string('profile_status')->nullable()->index()->after('person_id');
            });
        }

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('type')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('taggables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
            $table->morphs('taggable');
            $table->string('source')->nullable()->index();
            $table->timestamps();
            $table->unique(['tag_id', 'taggable_type', 'taggable_id'], 'taggables_unique_tag_target');
        });

        $this->backfillExternalReferences();
        $this->backfillProfileStatus();
        $this->dropLegacyPeopleColumns();
        $this->dropLegacyChurchColumns();
    }

    public function down(): void
    {
        if (Schema::hasTable('churches') && ! Schema::hasColumn('churches', 'pipedrive_id')) {
            Schema::table('churches', function (Blueprint $table) {
                $table->unsignedBigInteger('pipedrive_id')->nullable()->unique()->after('has_christian_school');
            });
        }

        if (Schema::hasTable('people')) {
            Schema::table('people', function (Blueprint $table) {
                if (! Schema::hasColumn('people', 'recruited_church_id')) {
                    $table->foreignId('recruited_church_id')->nullable()->after('phone')->constrained('churches')->nullOnDelete();
                }

                if (! Schema::hasColumn('people', 'hs_grad_year')) {
                    $table->unsignedSmallInteger('hs_grad_year')->nullable()->after('spouse_id');
                }

                if (! Schema::hasColumn('people', 'pbc_grad_year')) {
                    $table->unsignedSmallInteger('pbc_grad_year')->nullable()->after('hs_grad_year');
                }

                if (! Schema::hasColumn('people', 'major_studied')) {
                    $table->string('major_studied')->nullable()->after('pbc_grad_year');
                }

                if (! Schema::hasColumn('people', 'relationship_status')) {
                    $table->string('relationship_status')->default('never_attended')->after('major_studied');
                }

                if (! Schema::hasColumn('people', 'completion_status')) {
                    $table->string('completion_status')->nullable()->after('relationship_status');
                }

                if (! Schema::hasColumn('people', 'origin')) {
                    $table->string('origin')->nullable()->after('completion_status');
                }

                if (! Schema::hasColumn('people', 'majors_of_interest')) {
                    $table->json('majors_of_interest')->nullable()->after('unsubscribe');
                }

                if (! Schema::hasColumn('people', 'pipedrive_id')) {
                    $table->unsignedBigInteger('pipedrive_id')->nullable()->unique()->after('submitted_by');
                }

                if (! Schema::hasColumn('people', 'has_providence_profile')) {
                    $table->boolean('has_providence_profile')->default(false)->after('notes');
                }

                if (! Schema::hasColumn('people', 'ministry_role')) {
                    $table->string('ministry_role')->nullable()->after('has_providence_profile');
                }

                if (! Schema::hasColumn('people', 'interest_level')) {
                    $table->string('interest_level')->nullable()->after('ministry_role');
                }
            });
        }

        Schema::dropIfExists('taggables');
        Schema::dropIfExists('tags');

        if (Schema::hasTable('recruiting_profiles') && Schema::hasColumn('recruiting_profiles', 'profile_status')) {
            Schema::table('recruiting_profiles', function (Blueprint $table) {
                $table->dropColumn('profile_status');
            });
        }
    }

    private function backfillExternalReferences(): void
    {
        if (! Schema::hasTable('external_references')) {
            return;
        }

        $now = now();

        if (Schema::hasColumn('people', 'pipedrive_id')) {
            DB::table('people')
                ->whereNotNull('pipedrive_id')
                ->orderBy('id')
                ->select(['id', 'pipedrive_id'])
                ->chunkById(500, function ($people) use ($now) {
                    foreach ($people as $person) {
                        DB::table('external_references')->insertOrIgnore([
                            'referencable_type' => Person::class,
                            'referencable_id' => $person->id,
                            'source' => 'pipedrive',
                            'external_id' => (string) $person->pipedrive_id,
                            'last_synced_at' => $now,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                });
        }

        if (Schema::hasColumn('churches', 'pipedrive_id')) {
            DB::table('churches')
                ->whereNotNull('pipedrive_id')
                ->orderBy('id')
                ->select(['id', 'pipedrive_id'])
                ->chunkById(500, function ($churches) use ($now) {
                    foreach ($churches as $church) {
                        DB::table('external_references')->insertOrIgnore([
                            'referencable_type' => Church::class,
                            'referencable_id' => $church->id,
                            'source' => 'pipedrive',
                            'external_id' => (string) $church->pipedrive_id,
                            'last_synced_at' => $now,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                });
        }
    }

    private function backfillProfileStatus(): void
    {
        if (! Schema::hasColumn('people', 'relationship_status') || ! Schema::hasColumn('recruiting_profiles', 'profile_status')) {
            return;
        }

        DB::table('recruiting_profiles')
            ->join('people', 'people.id', '=', 'recruiting_profiles.person_id')
            ->whereIn('people.relationship_status', ['prospect', 'applicant', 'did_not_attend'])
            ->select(['recruiting_profiles.id', 'people.relationship_status'])
            ->orderBy('recruiting_profiles.id')
            ->chunk(500, function ($profiles) {
                foreach ($profiles as $profile) {
                    DB::table('recruiting_profiles')
                        ->where('id', $profile->id)
                        ->update(['profile_status' => $profile->relationship_status]);
                }
            });
    }

    private function dropLegacyPeopleColumns(): void
    {
        if (! Schema::hasTable('people')) {
            return;
        }

        Schema::table('people', function (Blueprint $table) {
            foreach ([
                'people_status_created_index',
                'people_profile_created_index',
                'people_interest_created_index',
                'people_role_created_index',
                'people_hs_grad_year_index',
                'people_pbc_grad_year_index',
                'people_origin_index',
            ] as $index) {
                try {
                    $table->dropIndex($index);
                } catch (Throwable) {
                    // Some environments may have already dropped these with prior schema changes.
                }
            }
        });

        if (Schema::hasColumn('people', 'pipedrive_id')) {
            Schema::table('people', function (Blueprint $table) {
                try {
                    $table->dropUnique('people_pipedrive_id_unique');
                } catch (Throwable) {
                    // Unique index may not exist in every test/database driver.
                }
            });
        }

        $columns = collect([
            'recruited_church_id',
            'hs_grad_year',
            'pbc_grad_year',
            'major_studied',
            'relationship_status',
            'completion_status',
            'origin',
            'majors_of_interest',
            'pipedrive_id',
            'has_providence_profile',
            'ministry_role',
            'interest_level',
        ])->filter(fn (string $column) => Schema::hasColumn('people', $column))->values()->all();

        if ($columns === []) {
            return;
        }

        Schema::table('people', function (Blueprint $table) use ($columns) {
            if (in_array('recruited_church_id', $columns, true)) {
                try {
                    $table->dropForeign(['recruited_church_id']);
                } catch (Throwable) {
                    // Foreign key name differs on SQLite and older schemas.
                }
            }

            $table->dropColumn($columns);
        });
    }

    private function dropLegacyChurchColumns(): void
    {
        if (! Schema::hasColumn('churches', 'pipedrive_id')) {
            return;
        }

        Schema::table('churches', function (Blueprint $table) {
            try {
                $table->dropUnique('churches_pipedrive_id_unique');
            } catch (Throwable) {
                // Unique index may not exist in every test/database driver.
            }
        });

        Schema::table('churches', function (Blueprint $table) {
            $table->dropColumn('pipedrive_id');
        });
    }
};
