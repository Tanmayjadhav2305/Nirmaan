<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('labour_attendances');

        if (Schema::hasTable('audit_logs')) {
            DB::table('audit_logs')
                ->where(function ($query) {
                    $query->where('auditable_type', 'labour_attendance')
                        ->orWhere('subject_type', 'labour_attendance');
                })
                ->delete();
        }
    }

    public function down(): void
    {
        Schema::create('labour_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('labour_contractor_id')->constrained('labour_contractors')->cascadeOnDelete();
            $table->date('attendance_date');
            $table->unsignedInteger('headcount');
            $table->string('remarks', 500)->nullable();
            $table->foreignId('logged_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(
                ['project_id', 'labour_contractor_id', 'attendance_date'],
                'labour_attendances_project_contractor_date_unique',
            );
            $table->index(['project_id', 'attendance_date']);
        });
    }
};
