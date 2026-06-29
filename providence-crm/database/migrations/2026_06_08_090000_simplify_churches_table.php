<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('churches', function (Blueprint $table) {
            $table->string('address_street')->nullable()->after('pastor');
            $table->string('address_city')->nullable()->after('address_street');
            $table->string('address_state', 2)->nullable()->after('address_city');
            $table->string('address_zip', 20)->nullable()->after('address_state');
            $table->boolean('has_christian_school')->default(false)->after('website');
        });

        DB::table('churches')->update([
            'address_city' => DB::raw('city'),
            'address_state' => DB::raw('state'),
            'has_christian_school' => DB::raw("CASE WHEN christian_school IS NULL OR christian_school = '' THEN 0 ELSE 1 END"),
        ]);

        Schema::table('churches', function (Blueprint $table) {
            $table->dropUnique('churches_pipedrive_id_unique');
        });

        Schema::table('churches', function (Blueprint $table) {
            $table->dropColumn([
                'city',
                'state',
                'christian_school',
                'po_box',
                'pipedrive_id',
                'latest_soul_winning_rating',
                'latest_recommend_returning',
                'total_visits',
                'notes',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('churches', function (Blueprint $table) {
            $table->string('city')->nullable()->after('pastor');
            $table->string('state', 2)->nullable()->after('city');
            $table->string('christian_school')->nullable()->after('website');
            $table->string('po_box')->nullable()->after('christian_school');
            $table->unsignedBigInteger('pipedrive_id')->nullable()->unique()->after('po_box');
            $table->unsignedTinyInteger('latest_soul_winning_rating')->nullable()->after('pipedrive_id');
            $table->unsignedTinyInteger('latest_recommend_returning')->nullable()->after('latest_soul_winning_rating');
            $table->unsignedInteger('total_visits')->default(0)->after('latest_recommend_returning');
            $table->text('notes')->nullable()->after('total_visits');
        });

        DB::table('churches')->update([
            'city' => DB::raw('address_city'),
            'state' => DB::raw('address_state'),
            'christian_school' => DB::raw("CASE WHEN has_christian_school = 1 THEN 'Yes' ELSE NULL END"),
        ]);

        Schema::table('churches', function (Blueprint $table) {
            $table->dropColumn([
                'address_street',
                'address_city',
                'address_state',
                'address_zip',
                'has_christian_school',
            ]);
        });
    }
};
