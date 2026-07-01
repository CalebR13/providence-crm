<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_runs', function (Blueprint $table) {
            $table->string('progress_step')->nullable()->after('status');
            $table->unsignedInteger('progress_current')->default(0)->after('progress_step');
            $table->unsignedInteger('progress_total')->nullable()->after('progress_current');
            $table->string('progress_message')->nullable()->after('progress_total');
        });
    }

    public function down(): void
    {
        Schema::table('import_runs', function (Blueprint $table) {
            $table->dropColumn([
                'progress_step',
                'progress_current',
                'progress_total',
                'progress_message',
            ]);
        });
    }
};
