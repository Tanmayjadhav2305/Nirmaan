<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A bill can carry several invoice pages or photos, not just one. */
    public function up(): void
    {
        Schema::create('supplier_bill_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_bill_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('disk', 32)->default('public');
            $table->string('original_name')->nullable();
            $table->timestamps();

            $table->index('supplier_bill_id');
        });

        // Carry over the single invoice every existing bill already has.
        DB::table('supplier_bills')
            ->whereNotNull('bill_photo_path')
            ->orderBy('id')
            ->each(function ($bill) {
                DB::table('supplier_bill_documents')->insert([
                    'supplier_bill_id' => $bill->id,
                    'path' => $bill->bill_photo_path,
                    'disk' => 'public',
                    'original_name' => basename($bill->bill_photo_path),
                    'created_at' => $bill->created_at ?? now(),
                    'updated_at' => $bill->updated_at ?? now(),
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_bill_documents');
    }
};
