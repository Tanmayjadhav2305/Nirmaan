<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Complaint;
use App\Models\Delivery;
use App\Models\Enquiry;
use App\Models\Flat;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SearchController extends Controller
{
    // Unified project search for the top bar

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        $q = trim((string) $request->string('q'));
        if (mb_strlen($q) < 2) {
            return response()->json(['data' => [], 'q' => $q]);
        }

        $like = $this->likeOperator();
        $term = '%'.$q.'%';
        $results = [];

        if ($user->hasRole(Role::KS, Role::MC, Role::GJ)) {
            Delivery::query()
                ->with(['supplier:id,name', 'material:id,name', 'lines.material:id,name'])
                ->where('project_id', $project->id)
                ->where(function ($builder) use ($term, $like) {
                    $builder->where('number', $like, $term)
                        ->orWhere('vehicle_no', $like, $term)
                        ->orWhere('challan_no', $like, $term)
                        ->orWhereHas('supplier', fn ($s) => $s->where('name', $like, $term))
                        ->orWhereHas('material', fn ($m) => $m->where('name', $like, $term))
                        ->orWhereHas('lines.material', fn ($m) => $m->where('name', $like, $term));
                })
                ->orderByDesc('id')
                ->limit(5)
                ->get()
                ->each(function (Delivery $d) use (&$results) {
                    $materials = $d->lines->map(fn ($line) => $line->material?->name)->filter()->implode(', ');
                    $results[] = [
                        'type' => 'delivery',
                        'id' => $d->id,
                        'title' => $d->number,
                        'subtitle' => trim(($materials !== '' ? $materials : ($d->material?->name ?? '')).' · '.($d->supplier?->name ?? '')),
                        'href' => '/materials/deliveries',
                    ];
                });

            SupplierBill::query()
                ->with('supplier:id,name')
                ->where('project_id', $project->id)
                ->where(function ($builder) use ($term, $like) {
                    $builder->where('bill_no', $like, $term)
                        ->orWhereHas('supplier', fn ($s) => $s->where('name', $like, $term));
                })
                ->orderByDesc('id')
                ->limit(5)
                ->get()
                ->each(function (SupplierBill $b) use (&$results) {
                    $results[] = [
                        'type' => 'bill',
                        'id' => $b->id,
                        'title' => $b->bill_no,
                        'subtitle' => ($b->supplier?->name ?? 'Supplier').' · '.$b->status,
                        'href' => '/materials/bills',
                    ];
                });

            Supplier::query()
                ->where('is_active', true)
                ->where('name', $like, $term)
                ->orderBy('name')
                ->limit(5)
                ->get()
                ->each(function (Supplier $s) use (&$results) {
                    $results[] = [
                        'type' => 'supplier',
                        'id' => $s->id,
                        'title' => $s->name,
                        'subtitle' => 'Supplier',
                        'href' => '/materials/deliveries',
                    ];
                });
        }

        if ($user->hasRole(Role::PS, Role::MC, Role::RM)) {
            Flat::query()
                ->where('project_id', $project->id)
                ->where(function ($builder) use ($term, $like, $q) {
                    $builder->where('wing', $like, $term)
                        ->orWhere('number', $like, $term)
                        ->orWhere('configuration', $like, $term);

                    if (preg_match('/^([A-Za-z]+)\s*-?\s*(\d+)$/', $q, $m)) {
                        $builder->orWhere(function ($inner) use ($like, $m) {
                            $inner->where('wing', $like, $m[1])
                                ->where('number', $like, '%'.$m[2].'%');
                        });
                    }
                })
                ->orderBy('wing')
                ->orderBy('number')
                ->limit(6)
                ->get()
                ->each(function (Flat $f) use (&$results) {
                    $results[] = [
                        'type' => 'flat',
                        'id' => $f->id,
                        'title' => $f->label(),
                        'subtitle' => trim(($f->configuration ?? '').' · '.$f->status),
                        'href' => '/customers/bookings',
                    ];
                });
        }

        if ($user->hasRole(Role::PS, Role::MC)) {
            Enquiry::query()
                ->where('project_id', $project->id)
                ->where(function ($builder) use ($term, $like) {
                    $builder->where('name', $like, $term)
                        ->orWhere('mobile', $like, $term);
                })
                ->orderByDesc('id')
                ->limit(5)
                ->get()
                ->each(function (Enquiry $e) use (&$results) {
                    $results[] = [
                        'type' => 'enquiry',
                        'id' => $e->id,
                        'title' => $e->name,
                        'subtitle' => ($e->mobile ?? '').' · '.$e->status,
                        'href' => '/customers/enquiries',
                    ];
                });

            Booking::query()
                ->with('flat:id,wing,number')
                ->where('project_id', $project->id)
                ->where(function ($builder) use ($term, $like) {
                    $builder->where('customer_name', $like, $term)
                        ->orWhere('customer_mobile', $like, $term);
                })
                ->orderByDesc('id')
                ->limit(5)
                ->get()
                ->each(function (Booking $b) use (&$results) {
                    $results[] = [
                        'type' => 'booking',
                        'id' => $b->id,
                        'title' => $b->customer_name,
                        'subtitle' => ($b->flat?->label() ?? 'Flat').' · '.$b->stage,
                        'href' => '/customers/bookings/'.$b->id,
                    ];
                });

            Complaint::query()
                ->with('flat:id,wing,number')
                ->where('project_id', $project->id)
                ->where(function ($builder) use ($term, $like) {
                    $builder->where('number', $like, $term)
                        ->orWhere('customer_name', $like, $term)
                        ->orWhere('type', $like, $term)
                        ->orWhere('description', $like, $term);
                })
                ->orderByDesc('id')
                ->limit(5)
                ->get()
                ->each(function (Complaint $c) use (&$results) {
                    $results[] = [
                        'type' => 'complaint',
                        'id' => $c->id,
                        'title' => $c->number,
                        'subtitle' => trim($c->type.' · '.($c->flat?->label() ?? '').' · '.$c->customer_name),
                        'href' => '/complaints/'.$c->id,
                    ];
                });
        }

        return response()->json([
            'q' => $q,
            'data' => array_slice($results, 0, 20),
        ]);
    }

    private function likeOperator(): string
    {
        return DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }
}
