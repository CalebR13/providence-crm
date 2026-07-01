<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropColumn([
                'personal_address',
                'location',
                'lead_source',
                'lead_type',
                'supporter',
                'bio',
                'potential_camps',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->text('personal_address')->nullable()->after('address_zip');
            $table->string('location')->nullable()->after('major_studied');
            $table->string('lead_source')->nullable()->after('card_photo_url');
            $table->string('lead_type')->nullable()->after('origin');
            $table->json('supporter')->nullable()->after('unsubscribe');
            $table->text('bio')->nullable()->after('supporter');
            $table->json('potential_camps')->nullable()->after('bio');
        });
    }
};
