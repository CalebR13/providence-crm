<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->foreignId('church_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title')->nullable();
            $table->string('gender')->nullable();
            $table->date('birthday')->nullable();
            $table->text('personal_address')->nullable();
            $table->string('maiden_name')->nullable();
            $table->string('spouse_name')->nullable();
            $table->foreignId('spouse_id')->nullable()->constrained('people')->nullOnDelete();
            $table->unsignedSmallInteger('hs_grad_year')->nullable();
            $table->unsignedSmallInteger('pbc_grad_year')->nullable();
            $table->string('location')->nullable();
            $table->string('relationship_status');
            $table->string('completion_status')->nullable();
            $table->string('origin')->nullable();
            $table->string('lead_type')->nullable();
            $table->boolean('mailing_list')->default(false);
            $table->boolean('interested_in_visiting')->default(false);
            $table->boolean('interested_in_applying')->default(false);
            $table->json('unsubscribe')->nullable();
            $table->json('supporter')->nullable();
            $table->text('bio')->nullable();
            $table->json('potential_camps')->nullable();
            $table->json('majors_of_interest')->nullable();
            $table->text('card_photo_url')->nullable();
            $table->string('lead_source')->nullable();
            $table->string('submitted_by')->nullable();
            $table->unsignedBigInteger('pipedrive_id')->nullable()->unique();
            $table->string('nationality')->nullable();
            $table->text('notes')->nullable();
            $table->string('recruiting_status')->nullable();
            $table->boolean('campus_visit')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('people');
    }
};
