<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_bills', function (Blueprint $table) {
            $table->index(['project_id', 'status', 'bill_date']);
            $table->index(['project_id', 'bill_date']);
        });
        Schema::table('deliveries', function (Blueprint $table) {
            $table->index(['project_id', 'supplier_id', 'status']);
        });
        Schema::table('enquiries', function (Blueprint $table) {
            $table->index(['project_id', 'created_at']);
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->index(['project_id', 'booking_date']);
        });
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->index(['project_id', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::table('supplier_bills', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'status', 'bill_date']);
            $table->dropIndex(['project_id', 'bill_date']);
        });
        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'supplier_id', 'status']);
        });
        Schema::table('enquiries', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'created_at']);
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'booking_date']);
        });
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'channel']);
        });
    }
};
