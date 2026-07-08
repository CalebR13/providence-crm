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
        if (! Schema::hasColumn('churches', 'search_text')) {
            Schema::table('churches', function (Blueprint $table) {
                $table->text('search_text')->nullable()->after('website');
            });
        }

        if (! $this->indexExists('churches', 'churches_address_city_index')) {
            Schema::table('churches', function (Blueprint $table) {
                $table->index('address_city', 'churches_address_city_index');
            });
        }

        if (! $this->indexExists('churches', 'churches_state_city_index')) {
            Schema::table('churches', function (Blueprint $table) {
                $table->index(['address_state', 'address_city'], 'churches_state_city_index');
            });
        }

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

        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true) && ! $this->indexExists('churches', 'churches_search_text_fulltext')) {
            Schema::table('churches', function (Blueprint $table) {
                $table->fullText('search_text', 'churches_search_text_fulltext');
            });
        }
    }

    public function down(): void
    {
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true) && $this->indexExists('churches', 'churches_search_text_fulltext')) {
            Schema::table('churches', function (Blueprint $table) {
                $table->dropFullText('churches_search_text_fulltext');
            });
        }

        if ($this->indexExists('churches', 'churches_address_city_index')) {
            Schema::table('churches', function (Blueprint $table) {
                $table->dropIndex('churches_address_city_index');
            });
        }

        if ($this->indexExists('churches', 'churches_state_city_index')) {
            Schema::table('churches', function (Blueprint $table) {
                $table->dropIndex('churches_state_city_index');
            });
        }

        if (Schema::hasColumn('churches', 'search_text')) {
            Schema::table('churches', function (Blueprint $table) {
                $table->dropColumn('search_text');
            });
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        $schema = Schema::getFacadeRoot();

        if (method_exists($schema, 'hasIndex')) {
            return $schema->hasIndex($table, $index);
        }

        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            return DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$index]) !== [];
        }

        if ($driver === 'sqlite') {
            return collect(DB::select("PRAGMA index_list('{$table}')"))
                ->contains(fn ($row) => ($row->name ?? null) === $index);
        }

        return false;
    }
};
