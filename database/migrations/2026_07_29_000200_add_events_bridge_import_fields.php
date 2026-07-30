<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('event_attendances', 'metadata')) {
            Schema::table('event_attendances', fn (Blueprint $table) => $table->json('metadata')->nullable()->after('source'));
        }

        if (! Schema::hasColumn('import_review_items', 'selected_church_id')) {
            Schema::table('import_review_items', fn (Blueprint $table) => $table->foreignId('selected_church_id')->nullable()->after('selected_person_id')->constrained('churches')->nullOnDelete());
        }
        if (! Schema::hasColumn('import_review_items', 'selected_user_id')) {
            Schema::table('import_review_items', fn (Blueprint $table) => $table->foreignId('selected_user_id')->nullable()->after('selected_church_id')->constrained('users')->nullOnDelete());
        }
    }

    public function down(): void
    {
        Schema::table('import_review_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('selected_user_id');
            $table->dropConstrainedForeignId('selected_church_id');
        });
        Schema::table('event_attendances', fn (Blueprint $table) => $table->dropColumn('metadata'));
    }
};
