<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('segment_scope_user_view', function (Blueprint $table) {
            $table->id();
            $table->foreignId('segment_scope_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['segment_scope_id', 'user_id']);
        });

        Schema::table('user_invitations', function (Blueprint $table) {
            $table->json('view_segment_scopes')->nullable()->after('segment_scopes');
        });
    }

    public function down(): void
    {
        Schema::table('user_invitations', function (Blueprint $table) {
            $table->dropColumn('view_segment_scopes');
        });

        Schema::dropIfExists('segment_scope_user_view');
    }
};
