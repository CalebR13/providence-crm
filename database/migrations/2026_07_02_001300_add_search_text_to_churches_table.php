<?php

use App\Models\Church;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('churches', function (Blueprint $table) {
            $table->text('search_text')->nullable()->after('website');
            $table->index('address_city', 'churches_address_city_index');
            $table->index(['address_state', 'address_city'], 'churches_state_city_index');
        });

        DB::table('churches')
            ->select(['id', 'name', 'pastor', 'address_street', 'address_city', 'address_state', 'address_zip', 'phone', 'email', 'website'])
            ->orderBy('id')
            ->chunkById(500, function ($churches): void {
                foreach ($churches as $church) {
                    DB::table('churches')
                        ->where('id', $church->id)
                        ->update(['search_text' => Church::makeSearchText(new Church((array) $church))]);
                }
            });

        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('churches', function (Blueprint $table) {
                $table->fullText('search_text', 'churches_search_text_fulltext');
            });
        }
    }

    public function down(): void
    {
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('churches', function (Blueprint $table) {
                $table->dropFullText('churches_search_text_fulltext');
            });
        }

        Schema::table('churches', function (Blueprint $table) {
            $table->dropIndex('churches_address_city_index');
            $table->dropIndex('churches_state_city_index');
            $table->dropColumn('search_text');
        });
    }
};
