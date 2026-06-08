<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropColumn(['interested_in_visiting', 'interested_in_applying', 'campus_visit']);
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->boolean('interested_in_visiting')->default(false)->after('mailing_list');
            $table->boolean('interested_in_applying')->default(false)->after('interested_in_visiting');
            $table->boolean('campus_visit')->default(false)->after('interest_level');
        });
    }
};
