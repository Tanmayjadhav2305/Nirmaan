<?php

namespace App\Services;

use App\Models\AgreedRate;
use App\Models\Delivery;
use App\Models\SupplierBill;
use App\Models\SupplierBillLine;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class BillMatchingService
{
    /**
     * @return array{
     *   deliveries: Collection<int, Delivery>,
     *   qty_on_bill: float,
     *   qty_matched: float,
     *   qty_ok: bool,
     *   agreed_rate: ?float,
     *   bill_rate: ?float,
     *   rate_ok: bool,
     *   payable_at_agreed: float,
     *   billed_total: float,
     *   saved_if_agreed: float
     * }
     */
    public function analyze(SupplierBill $bill): array
    {
        $bill->loadMissing(['lines.material', 'supplier']);

        /** @var SupplierBillLine|null $line */
        $line = $bill->lines->first();
        $materialId = $line?->material_id;
        $qtyOnBill = (float) ($line?->qty ?? 0);
        $billRate = $line ? (float) $line->rate_on_bill : null;

        // Period dates are calendar days in app timezone (IST); received_at is UTC.
        $tz = config('app.timezone');
        $periodStart = Carbon::parse($bill->period_from->toDateString(), $tz)->startOfDay()->utc();
        $periodEnd = Carbon::parse($bill->period_to->toDateString(), $tz)->endOfDay()->utc();

        $deliveries = Delivery::query()
            ->with(['attachments', 'material', 'supplier'])
            ->where('project_id', $bill->project_id)
            ->where('supplier_id', $bill->supplier_id)
            ->when($materialId, fn ($q) => $q->where('material_id', $materialId))
            ->whereIn('status', [Delivery::STATUS_NEW, Delivery::STATUS_UNBILLED])
            ->where('received_at', '>=', $periodStart)
            ->where('received_at', '<=', $periodEnd)
            ->orderBy('received_at')
            ->get();

        $qtyMatched = (float) $deliveries->sum('quantity');

        $agreed = null;
        if ($materialId) {
            $agreed = AgreedRate::query()
                ->where('project_id', $bill->project_id)
                ->where('supplier_id', $bill->supplier_id)
                ->where('material_id', $materialId)
                ->whereDate('applies_from', '<=', $bill->bill_date)
                ->orderByDesc('applies_from')
                ->first();
        }

        $agreedRate = $agreed ? (float) $agreed->rate : null;
        $variance = $agreed ? (float) $agreed->allowed_variance_pct : 0;
        $rateOk = true;
        if ($agreedRate !== null && $billRate !== null) {
            $max = $agreedRate * (1 + ($variance / 100));
            $rateOk = $billRate <= $max + 0.0001;
        }

        $payable = $agreedRate !== null ? round($qtyMatched * $agreedRate * (1 + ((float) $bill->gst_pct / 100)), 2) : 0.0;
        $billedTotal = (float) $bill->billed_amount;
        $saved = round($billedTotal - $payable, 2);

        return [
            'deliveries' => $deliveries,
            'qty_on_bill' => $qtyOnBill,
            'qty_matched' => $qtyMatched,
            'qty_ok' => abs($qtyOnBill - $qtyMatched) < 0.001,
            'agreed_rate' => $agreedRate,
            'bill_rate' => $billRate,
            'rate_ok' => $rateOk,
            'payable_at_agreed' => $payable,
            'billed_total' => $billedTotal,
            'saved_if_agreed' => $saved,
        ];
    }
}
