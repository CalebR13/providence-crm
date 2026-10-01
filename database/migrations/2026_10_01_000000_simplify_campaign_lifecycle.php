<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('campaigns')->where('status', 'draft')->update(['status' => 'active']);

        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropIndex(['type']);
            $table->dropColumn(['type', 'starts_on', 'ends_on']);
            $table->string('status')->default('active')->change();
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->string('type')->default('outreach')->index()->after('slug');
            $table->date('starts_on')->nullable()->after('event_year_id');
            $table->date('ends_on')->nullable()->after('starts_on');
            $table->string('status')->default('draft')->change();
        });
    }
};
