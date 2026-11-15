<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('gstin')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('materials', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('default_unit', 32);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('project_material_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('material_id')->constrained()->cascadeOnDelete();
            $table->decimal('planned_qty', 14, 3);
            $table->string('unit', 32);
            $table->timestamps();
            $table->unique(['project_id', 'material_id']);
        });

        Schema::create('unload_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('number')->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('material_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 32);
            $table->string('vehicle_no')->nullable();
            $table->string('challan_no')->nullable();
            $table->foreignId('unload_location_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('logged_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('received_at');
            $table->string('status', 32)->default('new'); // new|unbilled|billed
            $table->boolean('gps_inside_boundary')->nullable();
            $table->json('gps_meta')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'received_at']);
            $table->index(['project_id', 'status']);
        });

        Schema::create('delivery_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32); // material_photo|challan
            $table->string('path');
            $table->string('disk')->default('public');
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_attachments');
        Schema::dropIfExists('deliveries');
        Schema::dropIfExists('unload_locations');
        Schema::dropIfExists('project_material_plans');
        Schema::dropIfExists('materials');
        Schema::dropIfExists('suppliers');
    }
};
