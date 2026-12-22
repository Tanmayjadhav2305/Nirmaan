<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('material_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 32);
            $table->string('status', 32)->default('not_billed'); // not_billed|billed
            $table->string('billed_via', 16)->nullable(); // tick|bill
            $table->decimal('rate', 14, 2)->nullable();
            $table->decimal('amount', 14, 2)->nullable();
            $table->foreignId('billed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('billed_at')->nullable();
            $table->timestamps();

            $table->unique(['delivery_id', 'material_id']);
            $table->index(['status', 'billed_via']);
        });

        $now = now();
        foreach (DB::table('deliveries')->orderBy('id')->get() as $delivery) {
            $billed = $delivery->status === 'billed';
            DB::table('delivery_lines')->insert([
                'delivery_id' => $delivery->id,
                'material_id' => $delivery->material_id,
                'quantity' => $delivery->quantity,
                'unit' => $delivery->unit,
                'status' => $billed ? 'billed' : 'not_billed',
                'billed_via' => $billed ? 'bill' : null,
                'created_at' => $delivery->created_at ?? $now,
                'updated_at' => $delivery->updated_at ?? $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_lines');
    }
};
