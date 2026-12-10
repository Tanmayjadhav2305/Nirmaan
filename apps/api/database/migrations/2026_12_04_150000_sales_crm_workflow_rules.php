<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales workflow rules.
 *
 * bookings.flat_id was unique, so a flat could never be booked again after a
 * cancellation. It becomes a plain index; "one active booking per flat" is
 * enforced by BookingLifecycle under a row lock on the flat. Rolling back
 * restores the unique key and fails if a flat already has more than one booking.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->index('flat_id', 'bookings_flat_id_index');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique('bookings_flat_id_unique');
            $table->string('agreement_registration_no', 64)->nullable()->after('stage');
            $table->date('agreement_registered_on')->nullable()->after('agreement_registration_no');
            $table->date('possession_on')->nullable()->after('agreement_registered_on');
            $table->index(['enquiry_id', 'stage']);
            $table->index(['project_id', 'stage', 'next_follow_up_at']);
        });

        Schema::create('booking_stage_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->string('from_stage', 32);
            $table->string('to_stage', 32);
            $table->boolean('is_override')->default(false);
            $table->text('reason')->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['booking_id', 'id']);
        });

        Schema::table('booking_payments', function (Blueprint $table) {
            $table->text('overpayment_reason')->nullable()->after('rejection_reason');
            $table->foreignId('overpayment_authorized_by')->nullable()->after('overpayment_reason')
                ->constrained('users')->nullOnDelete();
        });

        Schema::table('enquiries', function (Blueprint $table) {
            $table->index(['project_id', 'status', 'next_follow_up_at']);
        });
    }

    public function down(): void
    {
        Schema::table('enquiries', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'status', 'next_follow_up_at']);
        });

        Schema::table('booking_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('overpayment_authorized_by');
            $table->dropColumn('overpayment_reason');
        });

        Schema::dropIfExists('booking_stage_changes');

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'stage', 'next_follow_up_at']);
            $table->dropIndex(['enquiry_id', 'stage']);
            $table->dropColumn(['agreement_registration_no', 'agreement_registered_on', 'possession_on']);
            $table->unique('flat_id');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex('bookings_flat_id_index');
        });
    }
};
