<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('labour_contractors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('trade', 64)->nullable();
            $table->string('mobile', 32)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['project_id', 'is_active']);
        });

        Schema::create('complaints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('number', 32);
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('flat_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_name');
            $table->string('customer_mobile', 32)->nullable();
            $table->string('received_by', 64)->nullable(); // WhatsApp / Call / Walk-in
            $table->string('type', 64);
            $table->string('location')->nullable();
            $table->string('priority', 16)->default('medium'); // high|medium|low
            $table->text('description');
            $table->string('status', 32)->default('new');
            $table->foreignId('assigned_engineer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('labour_contractor_id')->nullable()->constrained()->nullOnDelete();
            $table->text('labour_instruction')->nullable();
            $table->timestamp('work_on_at')->nullable();
            $table->date('fix_by');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->string('done_by')->nullable();
            $table->string('ponding_test', 32)->nullable(); // passed|failed|n_a
            $table->unsignedSmallInteger('reopen_count')->default(0);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'number']);
            $table->index(['project_id', 'status']);
            $table->index(['project_id', 'fix_by']);
            $table->index(['assigned_engineer_id', 'status']);
        });

        Schema::create('complaint_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complaint_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 32); // customer|before|after
            $table->string('path');
            $table->string('disk')->default('public');
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('complaint_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complaint_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 48); // created|assigned|labour_assigned|status_change|note|resolved|closed|reopened
            $table->text('body')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_events');
        Schema::dropIfExists('complaint_attachments');
        Schema::dropIfExists('complaints');
        Schema::dropIfExists('labour_contractors');
    }
};
