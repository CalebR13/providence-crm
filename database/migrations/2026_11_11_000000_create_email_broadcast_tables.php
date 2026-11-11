<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('subject')->nullable();
            $table->string('preheader')->nullable();
            $table->longText('source_html');
            $table->longText('html');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('email_broadcasts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('email_template_id')->nullable()->constrained('email_templates')->nullOnDelete();
            $table->string('subject')->nullable();
            $table->string('preheader')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->string('audience_source', 40);
            $table->json('audience_summary')->nullable();
            $table->timestamp('audience_captured_at')->nullable();
            $table->timestamp('test_sent_at')->nullable();
            $table->string('test_content_hash', 64)->nullable();
            $table->longText('html_snapshot')->nullable();
            $table->longText('text_snapshot')->nullable();
            $table->string('from_name')->nullable();
            $table->string('from_address')->nullable();
            $table->string('reply_to')->nullable();
            $table->unsignedInteger('recipient_count')->default(0);
            $table->unsignedInteger('eligible_count')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('unsubscribed_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('email_broadcast_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_broadcast_id')->constrained('email_broadcasts')->cascadeOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->string('email')->nullable()->index();
            $table->string('status', 20)->default('pending');
            $table->string('skip_reason', 40)->nullable();
            $table->string('unsubscribe_token', 64)->unique();
            $table->string('postmark_message_id')->nullable()->index();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->unique(['email_broadcast_id', 'person_id'], 'email_broadcast_recipients_broadcast_person_unique');
            $table->index(['email_broadcast_id', 'status'], 'email_broadcast_recipients_broadcast_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_broadcast_recipients');
        Schema::dropIfExists('email_broadcasts');
        Schema::dropIfExists('email_templates');
    }
};
