<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Additional site expenses: supervisors and engineers submit them with receipts,
 * accounts or the owner verify them. Only approved rows count towards a project's
 * additional expense. Purely additive; nothing existing is altered.
 */
return new class extends Migration
{
    private const DEFAULT_CATEGORIES = [
        'Labour',
        'Transport & freight',
        'Tools & equipment',
        'Fuel',
        'Repairs & maintenance',
        'Site office & utilities',
        'Food & refreshments',
        'Miscellaneous',
    ];

    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['project_id', 'name']);
        });

        Schema::create('project_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('number', 24);
            $table->foreignId('expense_category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->string('vendor_name', 160)->nullable();
            $table->decimal('amount', 14, 2);
            $table->date('expense_date');
            $table->boolean('no_receipt')->default(false);
            $table->string('no_receipt_reason', 255)->nullable();
            $table->string('status', 16)->default('pending'); // pending|approved|rejected|withdrawn
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->decimal('approved_amount', 14, 2)->nullable();
            $table->string('adjustment_reason', 500)->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'number']);
            $table->index(['project_id', 'status', 'expense_date']);
            $table->index(['project_id', 'submitted_by', 'status']);
            $table->index(['project_id', 'expense_category_id']);
            $table->index(['project_id', 'amount', 'expense_date']);
        });

        Schema::create('project_expense_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_expense_id')->constrained()->restrictOnDelete();
            $table->string('path');
            $table->string('disk', 32)->default('public');
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index('project_expense_id');
        });

        // Existing projects start with the standard categories; new projects get them on first use.
        $now = now();
        foreach (DB::table('projects')->pluck('id') as $projectId) {
            DB::table('expense_categories')->insert(array_map(fn (string $name) => [
                'project_id' => $projectId,
                'name' => $name,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ], self::DEFAULT_CATEGORIES));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_expense_attachments');
        Schema::dropIfExists('project_expenses');
        Schema::dropIfExists('expense_categories');
    }
};
