<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('wing', 16);
            $table->string('number', 32);
            $table->unsignedSmallInteger('floor')->nullable();
            $table->string('configuration', 32)->nullable(); // 1 BHK / 2 BHK / 3 BHK
            $table->decimal('carpet_area', 10, 2)->nullable();
            $table->string('status', 32)->default('available'); // available|booked
            $table->timestamps();

            $table->unique(['project_id', 'wing', 'number']);
            $table->index(['project_id', 'status']);
        });

        Schema::create('enquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('mobile', 32);
            $table->json('looking_for')->nullable(); // ["2 BHK"]
            $table->string('budget')->nullable();
            $table->string('interest')->nullable(); // Hot/Warm/Cold
            $table->string('came_through')->nullable();
            $table->date('plans_to_visit_office')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 32)->default('site_visit'); // site_visit|customer|booked|not_interested
            $table->timestamp('site_visit_at')->nullable();
            $table->timestamp('office_visit_at')->nullable();
            $table->foreignId('logged_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'status']);
            $table->index(['project_id', 'mobile']);
        });

        Schema::create('enquiry_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 32); // note|status_change|site_visit|office_visit
            $table->text('body')->nullable();
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('flat_id')->constrained()->restrictOnDelete();
            $table->string('customer_name');
            $table->string('customer_mobile', 32);
            $table->decimal('agreement_value', 14, 2);
            $table->string('parking')->nullable();
            $table->decimal('booking_amount', 14, 2)->default(0);
            $table->string('paid_by')->nullable();
            $table->date('booking_date');
            $table->string('stage', 32)->default('booked'); // booked|agreement_pending|agreement_registered|possession
            $table->timestamp('next_follow_up_at')->nullable();
            $table->string('next_follow_up_task')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique('flat_id');
            $table->index(['project_id', 'stage']);
            $table->index(['project_id', 'next_follow_up_at']);
        });

        Schema::create('booking_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamp('next_follow_up_at')->nullable();
            $table->string('task')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_notes');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('enquiry_activities');
        Schema::dropIfExists('enquiries');
        Schema::dropIfExists('flats');
    }
};
