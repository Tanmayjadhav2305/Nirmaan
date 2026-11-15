<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enquiries', function (Blueprint $table) {
            $table->timestamp('next_follow_up_at')->nullable()->after('office_visit_at');
            $table->string('next_follow_up_task')->nullable()->after('next_follow_up_at');
            $table->string('lost_reason')->nullable()->after('next_follow_up_task');
            $table->index(['project_id', 'next_follow_up_at']);
        });

        // Remap legacy enquiry statuses → new pipeline
        DB::table('enquiries')->where('status', 'site_visit')->update(['status' => 'visited']);
        DB::table('enquiries')->where('status', 'customer')->update(['status' => 'in_talks']);
        DB::table('enquiries')->where('status', 'not_interested')->update(['status' => 'lost']);

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('approval_status', 32)->default('pending')->after('stage');
            $table->foreignId('approved_by')->nullable()->after('approval_status')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->timestamp('cancelled_at')->nullable()->after('approved_at');
            $table->text('cancel_reason')->nullable()->after('cancelled_at');
            $table->foreignId('cancelled_by')->nullable()->after('cancel_reason')->constrained('users')->nullOnDelete();
            $table->index(['project_id', 'approval_status']);
        });

        // Existing bookings treated as already approved
        DB::table('bookings')->update([
            'approval_status' => 'approved',
            'approved_at' => now(),
        ]);

        Schema::create('payment_modes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['project_id', 'name']);
            $table->index(['project_id', 'is_active']);
        });

        Schema::create('booking_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_mode_id')->constrained('payment_modes')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('paid_on');
            $table->string('reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->string('approval_status', 32)->default('pending'); // pending|approved|rejected
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'approval_status']);
        });

        Schema::create('booking_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_mode_id')->nullable()->constrained('payment_modes')->nullOnDelete();
            $table->decimal('amount', 14, 2);
            $table->text('comments')->nullable();
            $table->string('status', 32)->default('pending'); // pending|rejected|paid
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->date('paid_on')->nullable();
            $table->string('reference', 120)->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_refunds');
        Schema::dropIfExists('booking_payments');
        Schema::dropIfExists('payment_modes');

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn([
                'approval_status',
                'approved_at',
                'cancelled_at',
                'cancel_reason',
            ]);
        });

        Schema::table('enquiries', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'next_follow_up_at']);
            $table->dropColumn(['next_follow_up_at', 'next_follow_up_task', 'lost_reason']);
        });
    }
};
