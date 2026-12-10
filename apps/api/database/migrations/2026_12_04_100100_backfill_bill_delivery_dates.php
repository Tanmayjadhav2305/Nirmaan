<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bills now record the date range of their linked deliveries in period_from/period_to
 * (previously a typed-in matching period). Recompute it for existing bills.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ranges = DB::table('bill_delivery')
            ->join('deliveries', 'deliveries.id', '=', 'bill_delivery.delivery_id')
            ->groupBy('bill_delivery.supplier_bill_id')
            ->selectRaw('bill_delivery.supplier_bill_id as bill_id, MIN(deliveries.received_at) as first_at, MAX(deliveries.received_at) as last_at')
            ->get();

        foreach ($ranges as $range) {
            DB::table('supplier_bills')->where('id', $range->bill_id)->update([
                'period_from' => substr((string) $range->first_at, 0, 10),
                'period_to' => substr((string) $range->last_at, 0, 10),
            ]);
        }
    }

    public function down(): void
    {
        // Original typed periods are not recoverable; the derived range stays.
    }
};
