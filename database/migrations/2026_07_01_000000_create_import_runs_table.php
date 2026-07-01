<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_runs', function (Blueprint $table) {
            $table->id();
            $table->string('type')->index();
            $table->string('mode')->index();
            $table->string('source')->index();
            $table->string('status')->index();
            $table->string('archive_path')->nullable();
            $table->unsignedBigInteger('started_by')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->integer('exit_code')->nullable();
            $table->json('summary')->nullable();
            $table->longText('output')->nullable();
            $table->longText('error')->nullable();
            $table->timestamps();

            $table->foreign('started_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_runs');
    }
};
