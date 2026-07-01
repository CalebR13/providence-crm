<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('resource', 40);
            $table->string('name');
            $table->string('visibility', 20)->default('private');
            $table->json('filters')->nullable();
            $table->json('columns')->nullable();
            $table->json('sort')->nullable();
            $table->unsignedSmallInteger('per_page')->default(50);
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['resource', 'visibility']);
            $table->index(['user_id', 'resource', 'is_default']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_views');
    }
};
