<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->string('mobile_phone', 50)->nullable()->after('phone');
            $table->string('home_phone', 50)->nullable()->after('mobile_phone');
            $table->string('preferred_phone_type', 20)->nullable()->after('home_phone');

            $table->index('mobile_phone', 'people_mobile_phone_index');
            $table->index('home_phone', 'people_home_phone_index');
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropIndex('people_mobile_phone_index');
            $table->dropIndex('people_home_phone_index');
            $table->dropColumn(['mobile_phone', 'home_phone', 'preferred_phone_type']);
        });
    }
};
