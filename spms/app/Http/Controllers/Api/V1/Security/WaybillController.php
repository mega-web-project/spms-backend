<?php

namespace App\Http\Controllers\Api\V1\Security;

use App\Events\RequestCreated;
use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\Alert;
use App\Models\GoodsItem;
use App\Models\Visit;
use App\Support\GoodsLines;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class WaybillController extends Controller
{
    // List shipments (visits that have goods items) + stats
    public function index(Request $request)
    {
        $query = Visit::whereHas('goods_items')
            ->with(['goods_items', 'vehicle', 'driver', 'visitor'])
            ->latest();

        if ($request->filled('visit_type')) {
            $query->where('visit_type', $request->visit_type);
        }

        $visits = $query->get();

        return response()->json([
            'total' => $visits->count(),
            'pending_verification' => $visits->where('goods_verified', false)->count(),
            'verified' => $visits->where('goods_verified', true)->count(),
            'discrepancies' => $visits->where('has_discrepancies', true)->count(),
            'records' => VisitResource::collection($visits),
        ]);
    }

    // Add goods/waybill items to an existing visit (after check-in)
    public function store(Request $request)
    {
        $validated = $request->validate([
            'visit_id' => 'required|exists:visits,id',

            // visit-level flags
            'brought_with_waybill' => 'nullable|boolean',
            'leaving_with_waybill' => 'nullable|boolean',
        ] + GoodsLines::rules(), GoodsLines::messages());

        $visit = Visit::findOrFail($validated['visit_id']);

        if ($locked = $this->completedVisitResponse($request, $visit)) {
            return $locked;
        }

        $rows = GoodsLines::rows($validated);

        if (! $rows) {
            return response()->json([
                'message' => 'At least one item is required (items or waybill_entries).',
            ], 422);
        }

        DB::transaction(function () use ($visit, $rows, $validated) {
            $visit->goods_items()->createMany($rows);

            $visitUpdates = [];
            if (Arr::exists($validated, 'brought_with_waybill')) {
                $visitUpdates['brought_with_waybill'] = (bool) $validated['brought_with_waybill'];
            }
            if (Arr::exists($validated, 'leaving_with_waybill')) {
                $visitUpdates['leaving_with_waybill'] = (bool) $validated['leaving_with_waybill'];
            }
            if (!empty($visitUpdates)) {
                $visit->update($visitUpdates);
            }
        });

        $visit->load('goods_items', 'vehicle', 'driver', 'visitor');
       

        return response()->json([
            'message' => 'Goods/waybill items added successfully',
            'visit' => new VisitResource($visit),
        ], 201);
    }

    // Show a single visit with goods items
    public function show($id)
    {
        $visit = Visit::with(['goods_items', 'vehicle', 'driver', 'visitor'])->findOrFail($id);
        return response()->json(new VisitResource($visit));
    }

    // Verify goods for a visit
    public function verify(Request $request)
    {
        $validated = $request->validate([
            'id' => 'required|exists:visits,id',
            'goods_verified' => 'required|boolean',
            // Optional: only send these when the check was really done
            'weight_checked' => 'sometimes|boolean',
            'photo_documented' => 'sometimes|boolean',
            'notes' => 'nullable|string',

            'brought_with_waybill' => 'nullable|boolean',
            'leaving_with_waybill' => 'nullable|boolean',

            'waybill_details' => 'nullable|array',
            'waybill_details.company' => 'nullable|string|max:255',
            'waybill_details.way_bill_number' => 'nullable|string|max:100',
            'waybill_details.item' => 'nullable|string|max:255',
            'waybill_details.description' => 'nullable|string',
            'waybill_details.quantity' => 'nullable|numeric|min:0',
            'waybill_details.units' => 'nullable|string|max:50',
            'waybill_details.remarks' => 'nullable|string',
            'waybill_details.from' => 'nullable|string|max:255',
            'waybill_details.destination' => 'nullable|string|max:255',
            'waybill_details.departure_date' => 'nullable|date',
            'waybill_details.arrival_date' => 'nullable|date',

            'items' => 'nullable|array',
            'items.*.id' => 'required_with:items|exists:goods_items,id',
            'items.*.has_discrepancy' => 'required_with:items|boolean',
            'items.*.discrepancy_note' => 'nullable|string',
        ]);

        $visit = Visit::findOrFail($validated['id']);

        if ($locked = $this->completedVisitResponse($request, $visit)) {
            return $locked;
        }

        $items = collect($validated['items'] ?? []);

        if ($items->isNotEmpty()) {
            $itemIds = $items->pluck('id')->unique()->values();
            $validItemIds = $visit->goods_items()->whereIn('id', $itemIds)->pluck('id');

            if ($validItemIds->count() !== $itemIds->count()) {
                return response()->json([
                    'message' => 'One or more items do not belong to this visit.',
                ], 422);
            }
        }

        // Otherwise a guard could clear a discrepancy here and skip approval at check-out
        $clearedIds = $items->reject(fn ($item) => (bool) $item['has_discrepancy'])->pluck('id');
        $clearsDiscrepancy = $visit->goods_items()
            ->whereIn('id', $clearedIds)
            ->where('has_discrepancy', true)
            ->exists();

        if ($clearsDiscrepancy && ! $request->user()->canApproveDiscrepancies()) {
            return response()->json([
                'message' => 'Only a supervisor or administrator can clear a reported discrepancy.',
            ], 403);
        }

        $discrepancyCount = 0;
        $hasDiscrepancies = false;

        DB::transaction(function () use ($visit, $items, $validated, &$discrepancyCount, &$hasDiscrepancies) {
            if ($items->isNotEmpty()) {
                foreach ($items as $item) {
                    $note = $item['has_discrepancy'] ? ($item['discrepancy_note'] ?? null) : null;

                    GoodsItem::where('id', $item['id'])->update([
                        'has_discrepancy' => $item['has_discrepancy'],
                        'discrepancy_note' => $note,
                    ]);
                }
            }

            $discrepancyCount = $visit->goods_items()->where('has_discrepancy', true)->count();
            $hasDiscrepancies = $discrepancyCount > 0;

            $visitUpdates = [
                'goods_verified' => $validated['goods_verified'],
                'has_discrepancies' => $hasDiscrepancies,
            ] + Arr::only($validated, ['weight_checked', 'photo_documented', 'notes']);

            if (Arr::exists($validated, 'brought_with_waybill')) {
                $visitUpdates['brought_with_waybill'] = (bool) $validated['brought_with_waybill'];
            }
            if (Arr::exists($validated, 'leaving_with_waybill')) {
                $visitUpdates['leaving_with_waybill'] = (bool) $validated['leaving_with_waybill'];
            }
            if (Arr::exists($validated, 'waybill_details')) {
                $visitUpdates['waybill_details'] = $validated['waybill_details'];
            }

            $visit->update($visitUpdates);
        });

        if ($hasDiscrepancies) {
            $visit->loadMissing('vehicle');
            $entityType = $visit->vehicle_id ? 'vehicle' : 'visit';
            $entityId = $visit->vehicle_id ?? $visit->id;
            $message = $this->buildDiscrepancyMessage($visit, $discrepancyCount);

            $alert = Alert::createIfNotExists([
                'type' => 'discrepancy',
                'severity' => 'medium',
                'message' => $message,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'resolved' => false,
            ]);

            if ($alert->message !== $message) {
                $alert->update(['message' => $message]);
            }
        }

        $visit->load('goods_items', 'vehicle', 'driver', 'visitor');
        broadcast(new RequestCreated($visit))->toOthers();

        return response()->json([
            'message' => 'Goods verification updated',
            'visit' => new VisitResource($visit),
        ]);
    }

    // Delete a single goods item
    public function destroyItem(Request $request, $id)
    {
        $item = GoodsItem::findOrFail($id);

        if ($locked = $this->completedVisitResponse($request, $item->visit)) {
            return $locked;
        }

        if ($item->has_discrepancy && ! $request->user()->canApproveDiscrepancies()) {
            return response()->json([
                'message' => 'Only a supervisor or administrator can remove an item with a reported discrepancy.',
            ], 403);
        }

        $item->delete();

        return response()->json(['message' => 'Goods item removed'], 200);
    }

    /**
     * Once a visit is over its goods are a finished record, which only a supervisor
     * or administrator may correct. Null if the user may go ahead.
     */
    private function completedVisitResponse(Request $request, Visit $visit): ?JsonResponse
    {
        if (! $visit->checked_out_at || $request->user()->canApproveDiscrepancies()) {
            return null;
        }

        return response()->json([
            'message' => 'This visit is already checked out. Only a supervisor or administrator can change its goods.',
        ], 403);
    }

    private function buildDiscrepancyMessage(Visit $visit, int $count): string
    {
        $plate = optional($visit->vehicle)->plate_number;
        $itemLabel = $count === 1 ? 'item' : 'items';

        return $plate
            ? "Goods discrepancy reported for vehicle {$plate} ({$count} {$itemLabel})"
            : "Goods discrepancy reported for visit {$visit->id} ({$count} {$itemLabel})";
    }
}
