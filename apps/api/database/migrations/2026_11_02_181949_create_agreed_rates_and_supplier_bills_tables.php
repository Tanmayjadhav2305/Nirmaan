<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agreed_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('material_id')->constrained()->cascadeOnDelete();
            $table->decimal('rate', 14, 2);
            $table->string('unit', 32);
            $table->decimal('allowed_variance_pct', 5, 2)->default(0);
            $table->date('applies_from');
            $table->foreignId('set_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            // Short name required: MySQL index identifiers max 64 chars.
            $table->index(
                ['project_id', 'supplier_id', 'material_id', 'applies_from'],
                'agreed_rates_lookup_idx',
            );
        });

        Schema::create('supplier_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('bill_no');
            $table->date('bill_date');
            $table->date('period_from');
            $table->date('period_to');
            $table->decimal('gst_pct', 5, 2)->default(0);
            $table->decimal('billed_amount', 14, 2)->default(0);
            $table->decimal('approved_amount', 14, 2)->nullable();
            $table->decimal('saved_amount', 14, 2)->nullable();
            $table->string('status', 32)->default('to_check'); // to_check|ready_for_tally|posted_in_tally|sent_back
            $table->string('send_back_reason')->nullable();
            $table->foreignId('entered_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->string('bill_photo_path')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'supplier_id', 'bill_no']);
        });

        Schema::create('supplier_bill_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_bill_id')->constrained()->cascadeOnDelete();
            $table->foreignId('material_id')->constrained()->restrictOnDelete();
            $table->decimal('qty', 14, 3);
            $table->string('unit', 32);
            $table->decimal('rate_on_bill', 14, 2);
            $table->decimal('amount', 14, 2);
            $table->timestamps();
        });

        Schema::create('bill_delivery', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_bill_id')->constrained()->cascadeOnDelete();
            $table->foreignId('delivery_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['supplier_bill_id', 'delivery_id']);
            $table->unique('delivery_id'); // one bill per delivery
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_delivery');
        Schema::dropIfExists('supplier_bill_lines');
        Schema::dropIfExists('supplier_bills');
        Schema::dropIfExists('agreed_rates');
    }
};
