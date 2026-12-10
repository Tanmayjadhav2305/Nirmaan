<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery-based supplier billing: deliveries are Not billed / Billed, bills are
 * Pending / Approved / Sent back, every bill action is logged, and the Tally
 * reconciliation snapshot table is retired.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->string('remarks', 500)->nullable()->after('challan_no');
        });

        DB::table('deliveries')
            ->whereIn('status', ['new', 'unbilled'])
            ->update(['status' => 'not_billed']);

        Schema::table('supplier_bills', function (Blueprint $table) {
            $table->foreignId('approved_by')->nullable()->after('checked_at')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
        });

        DB::table('supplier_bills')->where('status', 'to_check')->update(['status' => 'pending']);

        DB::table('supplier_bills')
            ->whereIn('status', ['ready_for_tally', 'posted_in_tally'])
            ->update([
                'status' => 'approved',
                'approved_by' => DB::raw('checked_by'),
                'approved_at' => DB::raw('checked_at'),
            ]);

        Schema::table('supplier_bill_lines', function (Blueprint $table) {
            $table->decimal('delivered_qty', 14, 3)->nullable()->after('qty');
        });

        Schema::create('supplier_bill_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_bill_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 32); // created|updated|resubmitted|sent_back|approved
            $table->string('note', 500)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['supplier_bill_id', 'id']);
        });

        $this->backfillHistory();

        Schema::dropIfExists('tally_snapshots');
    }

    public function down(): void
    {
        Schema::create('tally_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('material_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2)->default(0);
            $table->decimal('avg_rate', 14, 2)->nullable();
            $table->date('as_of');
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'material_id', 'as_of']);
        });

        Schema::dropIfExists('supplier_bill_events');

        Schema::table('supplier_bill_lines', function (Blueprint $table) {
            $table->dropColumn('delivered_qty');
        });

        DB::table('supplier_bills')->where('status', 'approved')->update(['status' => 'ready_for_tally']);
        DB::table('supplier_bills')->where('status', 'pending')->update(['status' => 'to_check']);

        Schema::table('supplier_bills', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn('approved_at');
        });

        DB::table('deliveries')->where('status', 'not_billed')->update(['status' => 'unbilled']);

        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropColumn('remarks');
        });
    }

    private function backfillHistory(): void
    {
        $bills = DB::table('supplier_bills')->orderBy('id')->get();

        foreach ($bills as $bill) {
            DB::table('supplier_bill_events')->insert([
                'supplier_bill_id' => $bill->id,
                'user_id' => $bill->entered_by,
                'action' => 'created',
                'note' => null,
                'meta' => null,
                'created_at' => $bill->created_at,
            ]);

            if ($bill->status === 'approved' && $bill->checked_at) {
                DB::table('supplier_bill_events')->insert([
                    'supplier_bill_id' => $bill->id,
                    'user_id' => $bill->checked_by,
                    'action' => 'approved',
                    'note' => null,
                    'meta' => null,
                    'created_at' => $bill->checked_at,
                ]);
            }

            if ($bill->status === 'sent_back' && $bill->checked_at) {
                DB::table('supplier_bill_events')->insert([
                    'supplier_bill_id' => $bill->id,
                    'user_id' => $bill->checked_by,
                    'action' => 'sent_back',
                    'note' => $bill->send_back_reason,
                    'meta' => null,
                    'created_at' => $bill->checked_at,
                ]);
            }

            $delivered = DB::table('bill_delivery')
                ->join('deliveries', 'deliveries.id', '=', 'bill_delivery.delivery_id')
                ->where('bill_delivery.supplier_bill_id', $bill->id)
                ->get(['deliveries.material_id', 'deliveries.unit', 'deliveries.quantity']);

            if ($delivered->isEmpty()) {
                continue;
            }

            $lines = DB::table('supplier_bill_lines')->where('supplier_bill_id', $bill->id)->get();
            foreach ($lines as $line) {
                $qty = $delivered
                    ->filter(fn ($d) => (int) $d->material_id === (int) $line->material_id
                        && strcasecmp(trim($d->unit), trim($line->unit)) === 0)
                    ->sum(fn ($d) => (float) $d->quantity);

                DB::table('supplier_bill_lines')->where('id', $line->id)->update(['delivered_qty' => $qty]);
            }
        }
    }
};
