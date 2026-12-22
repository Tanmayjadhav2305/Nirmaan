<?php

namespace App\Services;

use App\Models\AgreedRate;
use App\Models\Delivery;
use App\Models\DeliveryAttachment;
use App\Models\SupplierBill;
use App\Models\SupplierBillLine;
use Illuminate\Support\Collection;

/**
 * Compares a bill against the deliveries attached to it. Quantity differences
 * and missing invoice/lines block approval; rate differences are warnings only.
 */
class BillVerificationService
{
    private const QTY_EPSILON = 0.0005;

    public static function groupKey(int $materialId, string $unit): string
    {
        return $materialId.'|'.strtolower(trim($unit));
    }

    /**
     * Delivered quantity per material + unit. Different units are never added together.
     *
     * @param  Collection<int, Delivery>  $deliveries
     * @return array<string, array{material_id: int, material: ?string, unit: string, delivered_qty: float, delivery_count: int}>
     */
    public static function groupDeliveries(Collection $deliveries): array
    {
        $groups = [];
        foreach ($deliveries as $delivery) {
            $rows = $delivery->relationLoaded('lines') && $delivery->lines->isNotEmpty()
                ? $delivery->lines
                : collect([(object) [
                    'material_id' => $delivery->material_id,
                    'unit' => $delivery->unit,
                    'quantity' => $delivery->quantity,
                    'material' => $delivery->material,
                ]]);

            foreach ($rows as $row) {
                $key = self::groupKey((int) $row->material_id, (string) $row->unit);
                $groups[$key] ??= [
                    'material_id' => (int) $row->material_id,
                    'material' => $row->material?->name ?? $delivery->material?->name,
                    'unit' => trim((string) $row->unit),
                    'delivered_qty' => 0.0,
                    'delivery_count' => 0,
                ];
                $groups[$key]['delivered_qty'] = round($groups[$key]['delivered_qty'] + (float) $row->quantity, 3);
                $groups[$key]['delivery_count']++;
            }
        }

        return $groups;
    }

    public function verify(SupplierBill $bill): array
    {
        $bill->loadMissing(['lines.material', 'deliveries.material', 'deliveries.lines.material', 'deliveries.attachments']);

        $groups = self::groupDeliveries($bill->deliveries);
        $blocking = [];
        $warnings = [];
        $lines = [];
        $seen = [];

        foreach ($bill->lines as $line) {
            $key = self::groupKey((int) $line->material_id, (string) $line->unit);
            $seen[$key] = true;
            $materialName = $line->material?->name ?? 'Material';

            $delivered = (float) ($groups[$key]['delivered_qty'] ?? 0);
            $invoiceQty = (float) $line->qty;
            $diff = round($invoiceQty - $delivered, 3);
            $qtyOk = abs($diff) < self::QTY_EPSILON;

            if (! $qtyOk) {
                $blocking[] = $diff > 0
                    ? sprintf('%s: invoice has %s %s more than delivered.', $materialName, $this->num(abs($diff)), $line->unit)
                    : sprintf('%s: invoice has %s %s less than delivered.', $materialName, $this->num(abs($diff)), $line->unit);
            }

            [$rateInfo, $rateWarning] = $this->rateCheck($bill, $line, $materialName);
            if ($rateWarning) {
                $warnings[] = $rateWarning;
            }

            $lines[] = [
                'material_id' => (int) $line->material_id,
                'material' => $materialName,
                'unit' => $line->unit,
                'delivered_qty' => $delivered,
                'invoice_qty' => $invoiceQty,
                'qty_diff' => $diff,
                'qty_ok' => $qtyOk,
                'rate_on_bill' => (float) $line->rate_on_bill,
                'amount' => (float) $line->amount,
                ...$rateInfo,
            ];
        }

        foreach ($groups as $key => $group) {
            if (! isset($seen[$key])) {
                $blocking[] = sprintf(
                    '%s (%s): delivered %s but not on the invoice.',
                    $group['material'] ?? 'Material',
                    $group['unit'],
                    $this->num($group['delivered_qty']),
                );
            }
        }

        if ($bill->deliveries->isEmpty()) {
            $blocking[] = 'No deliveries are linked to this bill. Edit the bill and select deliveries.';
        }

        $invoiceUploaded = $bill->documents()->exists();
        if (! $invoiceUploaded) {
            $blocking[] = 'Invoice document is not uploaded.';
        }

        $missingChallan = $bill->deliveries
            ->filter(fn (Delivery $d) => ! $d->attachments->contains('type', DeliveryAttachment::TYPE_CHALLAN))
            ->pluck('number')
            ->values()
            ->all();
        if ($missingChallan) {
            $warnings[] = 'No challan photo on '.implode(', ', $missingChallan).'.';
        }

        $subtotal = round(collect($lines)->sum('amount'), 2);
        $gstPct = (float) $bill->gst_pct;

        return [
            'lines' => $lines,
            'blocking' => $blocking,
            'warnings' => $warnings,
            'qty_ok' => collect($lines)->every(fn ($l) => $l['qty_ok']) && count($seen) >= count($groups),
            'rate_ok' => collect($lines)->every(fn ($l) => $l['rate_ok'] !== false),
            'documents' => [
                'invoice_uploaded' => $invoiceUploaded,
                'deliveries_missing_challan' => $missingChallan,
            ],
            'totals' => [
                'subtotal' => $subtotal,
                'gst_pct' => $gstPct,
                'gst_amount' => round($subtotal * $gstPct / 100, 2),
                'total' => (float) $bill->billed_amount,
            ],
            'can_approve' => $bill->status === SupplierBill::STATUS_PENDING && $blocking === [],
        ];
    }

    /**
     * @return array{0: array{agreed_rate: ?float, agreed_unit: ?string, rate_ok: ?bool, rate_diff: ?float}, 1: ?string}
     */
    private function rateCheck(SupplierBill $bill, SupplierBillLine $line, string $materialName): array
    {
        $agreed = AgreedRate::query()
            ->where('project_id', $bill->project_id)
            ->where('supplier_id', $bill->supplier_id)
            ->where('material_id', $line->material_id)
            ->whereDate('applies_from', '<=', $bill->bill_date)
            ->orderByDesc('applies_from')
            ->orderByDesc('id')
            ->first();

        if (! $agreed) {
            return [
                ['agreed_rate' => null, 'agreed_unit' => null, 'rate_ok' => null, 'rate_diff' => null],
                sprintf('%s: no agreed rate set for this supplier.', $materialName),
            ];
        }

        $agreedRate = (float) $agreed->rate;
        $info = ['agreed_rate' => $agreedRate, 'agreed_unit' => $agreed->unit, 'rate_ok' => null, 'rate_diff' => null];

        if (strcasecmp(trim($agreed->unit), trim($line->unit)) !== 0) {
            return [
                $info,
                sprintf('%s: agreed rate is per %s but invoice is per %s — not compared.', $materialName, $agreed->unit, $line->unit),
            ];
        }

        $billRate = (float) $line->rate_on_bill;
        $max = $agreedRate * (1 + ((float) $agreed->allowed_variance_pct / 100));
        $info['rate_ok'] = $billRate <= $max + 0.0001;
        $info['rate_diff'] = round($billRate - $agreedRate, 2);

        $warning = $info['rate_ok'] ? null : sprintf(
            '%s: invoice rate ₹%s is above agreed ₹%s per %s.',
            $materialName,
            $this->num($billRate),
            $this->num($agreedRate),
            $line->unit,
        );

        return [$info, $warning];
    }

    private function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }
}
