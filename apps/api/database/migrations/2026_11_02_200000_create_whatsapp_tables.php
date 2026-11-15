<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('wa_id', 32)->unique(); // E.164 digits from Meta
            $table->string('display_phone', 32)->nullable();
            $table->string('profile_name')->nullable();
            $table->boolean('opted_in')->default(false);
            $table->timestamp('opted_in_at')->nullable();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('whatsapp_contact_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 16); // inbound|outbound
            $table->string('wa_message_id')->nullable()->index();
            $table->string('type', 32)->default('text'); // text|image|template|status
            $table->text('body')->nullable();
            $table->string('media_id')->nullable();
            $table->string('media_path')->nullable();
            $table->string('template_name')->nullable();
            $table->string('status', 32)->nullable(); // received|queued|sent|delivered|read|failed
            $table->foreignId('complaint_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('matched')->default(false);
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'matched', 'direction']);
        });

        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 32)->default('whatsapp');
            $table->string('event', 64); // complaint_resolved|follow_up_reminder
            $table->string('to_phone', 32)->nullable();
            $table->string('status', 32)->default('queued');
            $table->string('provider_message_id')->nullable();
            $table->json('payload')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('whatsapp_contacts');
    }
};
