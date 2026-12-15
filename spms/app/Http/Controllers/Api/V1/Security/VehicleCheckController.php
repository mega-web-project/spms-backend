<?php

namespace App\Http\Controllers\Api\V1\Security;

use App\Http\Controllers\Controller;
use App\Models\Vehicles;
use App\Models\Drivers;
use App\Models\Visit;
use App\Models\Alert;
use App\Models\GoodsItem;
use App\Models\User;
use App\Models\VehicleMovement;
use App\Support\CredentialCheck;
use App\Support\GoodsLines;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Events\RequestCreated;
use App\Http\Resources\VisitResource;

class VehicleCheckController extends Controller
{
    /**
     * VEHICLE CHECK-IN
     */
    // public function checkIn(Request $request)
    // {
    //     $request->validate([
    //         // Vehicle
    //         'vehicle_id' => 'nullable|exists:vehicles,id',
    //         'plate_number' => 'required|string',
    //         'vehicle_type' => 'required|string',
    //         'make' => 'string',
    //         'model' => 'string',
    //         'color' => 'string',
    //         'vehicle_company' => 'nullable|string',

    //         // Driver
    //         'driver_id' => 'nullable|exists:drivers,id',
    //         'driver_name' => 'required|string',
    //         'driver_phone' => 'required|string',
    //         'driver_company' => 'nullable|string',
    //         'driver_license' => 'nullable|string',

    //         // Visit
    //         'purpose' => 'nullable|string',
    //         'assigned_bay' => 'nullable|string',

    //         // Goods
    //         'items' => 'nullable|array',
    //         'items.*.description' => 'required_with:items|string',
    //         'items.*.quantity' => 'required_with:items|integer|min:1',
    //         'items.*.unit' => 'nullable|string|max:50',
    //         'items.*.reference_doc' => 'nullable|string|max:255',
    //     ]);

    //     DB::beginTransaction();

    //     try {
    //         // =========================
    //         // DRIVER: check if exists by phone
    //         // =========================
    //         if (!empty($request->driver_id)) {
    //             $driver = Drivers::findOrFail($request->driver_id);
    //         } else {
    //             $driver = Drivers::where('phone', $request->driver_phone)->first();
    //             if (!$driver) {
    //                 $driver = Drivers::create([
    //                     'full_name' => $request->driver_name,
    //                     'phone' => $request->driver_phone,
    //                     'company' => $request->driver_company ?? null,
    //                     'license_number' => $request->driver_license ?? null,
    //                 ]);
    //             }
    //         }

    //         // =========================
    //         // VEHICLE: check if exists by plate_number
    //         // =========================
    //         if (!empty($request->vehicle_id)) {
    //             $vehicle = Vehicles::findOrFail($request->vehicle_id);
    //         } else {
    //             $vehicle = Vehicles::where('plate_number', $request->plate_number)->first();
    //             if (!$vehicle) {
    //                 $vehicle = Vehicles::create([
    //                     'driver_id' => $driver->id,
    //                     'plate_number' => $request->plate_number,
    //                     'vehicle_type' => $request->vehicle_type,
    //                     'make' => $request->make,
    //                     'model' => $request->model,
    //                     'color' => $request->color,
    //                     'company' => $request->vehicle_company ?? null,
    //                 ]);
    //             }
    //         }

    //         // =========================
    //         // PREVENT DOUBLE CHECK-IN
    //         // =========================
    //         $alreadyInside = Visit::where('vehicle_id', $vehicle->id)
    //             ->where('status', 'checked_in')
    //             ->first();

    //         if ($alreadyInside) {
    //             return response()->json([
    //                 'message' => 'This vehicle is already checked in.'
    //             ], 400);
    //         }

    //         // =========================
    //         // CREATE VISIT
    //         // =========================
    //         $visit = Visit::create([
    //             'visit_type' => 'vehicles',
    //             'vehicle_id' => $vehicle->id,
    //             'driver_id' => $driver->id,
    //             'purpose' => $request->purpose ?? null,
    //             'assigned_bay' => $request->assigned_bay ?? null,
    //             'checked_in_at' => now(),
    //             'status' => 'checked_in',
    //         ]);

    //         // =========================
    //         // GOODS ITEMS
    //         // =========================
    //         if (!empty($request->items)) {
    //             foreach ($request->items as $item) {
    //                 $visit->goods_items()->create([
    //                     'description' => $item['description'],
    //                     'quantity' => $item['quantity'],
    //                     'unit' => $item['unit'] ?? 'pcs',
    //                     'reference_doc' => $item['reference_doc'] ?? null,
    //                 ]);
    //             }
    //         }

    //         DB::commit();
    //     } catch (\Throwable $e) {
    //         DB::rollBack();
    //         throw $e;
    //     }

    //     $visit->load('vehicle', 'driver', 'goods_items');
    //     broadcast(new RequestCreated($visit))->toOthers();

    //     return response()->json([
    //         'message' => 'Vehicle checked in successfully',
    //         'visit' => new VisitResource($visit),
    //     ], 201);
    // }
public function checkIn(Request $request)
{
    $checkerId = auth('sanctum')->id() ?? auth()->id() ?? $request->user()?->id;

    // =========================
    // NORMALIZE FRONTEND VALUES
    // (Fixes "N/A" bigint error)
    // =========================
    $request->merge([
        'vehicle_id' => ($request->vehicle_id === 'N/A' || $request->vehicle_id === '') 
            ? null 
            : $request->vehicle_id,

        'driver_id' => ($request->driver_id === 'N/A' || $request->driver_id === '') 
            ? null 
            : $request->driver_id,
    ]);

    // =========================
    // VALIDATION
    // =========================
    // A vehicle we have not seen before needs every detail the vehicles table requires
    $isNewVehicle = ! $request->filled('vehicle_id')
        && ! Vehicles::withTrashed()->where('plate_number', $request->input('plate_number'))->exists();
    $vehicleDetail = $isNewVehicle ? 'required|string|max:255' : 'nullable|string|max:255';

    $validated = $request->validate([
        // Vehicle
        'vehicle_id' => 'nullable|integer|exists:vehicles,id',
        'plate_number' => 'required_without:vehicle_id|string',
        'vehicle_type' => 'required_without:vehicle_id|string',
        'make' => $vehicleDetail,
        'model' => $vehicleDetail,
        'color' => $vehicleDetail,
        'vehicle_company' => $vehicleDetail,

        // Driver
        'driver_id' => 'nullable|integer|exists:drivers,id',
        'driver_name' => 'required_without:driver_id|string',
        'driver_phone' => 'required_without:driver_id|string',
        // 'driver_company' => 'nullable|string',
        'driver_license' => 'nullable|string',

        // Visit
        'purpose' => 'required|string|max:255',
        'assigned_bay' => 'nullable|string',

        // Way bill the driver arrived with
        'brought_with_waybill' => 'nullable|boolean',
    ] + GoodsLines::rules(), GoodsLines::messages());

    $goods = GoodsLines::rows($validated);

    DB::beginTransaction();

    try {
        // =========================
        // DRIVER: auto-select or create
        // =========================
        if ($request->filled('driver_id')) {
            $driver = Drivers::withTrashed()->findOrFail($request->driver_id);
        } else {
            // Drivers can share a phone, so the name has to match too
            $driver = Drivers::withTrashed()->samePerson($request->driver_name, $request->driver_phone)->first();

            if (!$driver) {
                $driver = Drivers::create([
                    'full_name' => $request->driver_name,
                    'phone' => $request->driver_phone,
                    // 'company' => $request->driver_company,
                    'license_number' => $request->driver_license,
                ]);
            }
        }

        // =========================
        // VEHICLE: auto-select or create
        // =========================
        if ($request->filled('vehicle_id')) {
            $vehicle = Vehicles::withTrashed()->findOrFail($request->vehicle_id);
        } else {
            $vehicle = Vehicles::withTrashed()->where('plate_number', $request->plate_number)->first();

            if (!$vehicle) {
                $vehicle = Vehicles::create([
                    'driver_id' => $driver->id,
                    'plate_number' => $request->plate_number,
                    'vehicle_type' => $request->vehicle_type,
                    'make' => $request->make,
                    'model' => $request->model,
                    'color' => $request->color,
                    'company' => $request->vehicle_company,
                ]);
            }
        }

        // Deleted from the registration list, but back at the gate
        foreach ([$driver, $vehicle] as $record) {
            if ($record->trashed()) {
                $record->restore();
            }
        }

        // =========================
        // PREVENT DOUBLE CHECK-IN
        // =========================
        // A company vehicle coming back from a trip is logged on its chit, not as a new visit
        if ($trip = VehicleMovement::out()->where('vehicle_id', $vehicle->id)->first()) {
            DB::rollBack();

            return response()->json([
                'message' => "This company vehicle is out on {$trip->chit_number}. Log its return under Vehicle Movement.",
            ], 422);
        }

        $alreadyInside = Visit::where('vehicle_id', $vehicle->id)
            ->where('status', 'checked_in')
            ->exists();

        if ($alreadyInside) {
            DB::rollBack();

            return response()->json([
                'message' => 'This vehicle is already checked in.'
            ], 400);
        }

        // =========================
        // CREATE VISIT
        // =========================
        $visit = Visit::create([
            'visit_type' => 'vehicles',
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'purpose' => $request->purpose,
            'assigned_bay' => $request->assigned_bay,
            'checked_in_at' => now(),
            'checked_in_by' => $checkerId,
            'status' => 'checked_in',
            'brought_with_waybill' => (bool) ($validated['brought_with_waybill'] ?? false),
        ]);

        // =========================
        // GOODS ITEMS
        // =========================
        $visit->goods_items()->createMany($goods);

        DB::commit();
    } catch (\Throwable $e) {
        DB::rollBack();
        throw $e;
    }

    // =========================
    // LOAD & BROADCAST
    // =========================
    $visit->load('vehicle', 'driver', 'goods_items', 'checkedInBy');
    broadcast(new RequestCreated($visit))->toOthers();

    return response()->json([
        'message' => 'Vehicle checked in successfully',
        'visit' => new VisitResource($visit),
    ], 201);
}
    /**
     * VEHICLE CHECK-OUT
     */
    public function checkOut(Request $request, $visitId)
    {
        $checkerId = auth('sanctum')->id() ?? auth()->id() ?? $request->user()?->id;

        $validated = $request->validate([
            'goods_verified' => 'required|boolean',
            'weight_checked' => 'required|boolean',
            'photo_documented' => 'required|boolean',
            'notes' => 'nullable|string',
            'items' => 'nullable|array',
            'items.*.id' => 'required_with:items|exists:goods_items,id',
            'items.*.has_discrepancy' => 'required_with:items|boolean',
            'items.*.discrepancy_note' => 'nullable|string',

            // Way bill the driver leaves with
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

            // Supervisor's own login, needed when goods have a discrepancy
            'supervisor_email' => 'nullable|string|email',
            'supervisor_password' => 'nullable|string',
        ]);

        $visit = Visit::findOrFail($visitId);

        if ($visit->visit_type === 'visitors') {
            return response()->json([
                'message' => 'This is a visitor visit. Use visitor check-out.',
            ], 422);
        }

        if ($visit->checked_out_at) {
            return response()->json([
                'message' => 'Vehicle already checked out',
            ], 400);
        }

        $items = collect($validated['items'] ?? []);

        if ($items->isNotEmpty()) {
            $itemIds = $items->pluck('id')->unique()->values();
            $validItemIds = $visit->goods_items()
                ->whereIn('id', $itemIds)
                ->pluck('id');

            if ($validItemIds->count() !== $itemIds->count()) {
                return response()->json([
                    'message' => 'One or more items do not belong to this visit.',
                ], 422);
            }
        }

        // Already-reported discrepancies count too, so clearing one here also needs approval
        $needsApproval = $items->contains(fn ($item) => (bool) $item['has_discrepancy'])
            || $visit->goods_items()->where('has_discrepancy', true)->exists();
        $approver = null;

        if ($needsApproval) {
            $approver = $this->discrepancyApprover($request, $validated);

            if (! $approver) {
                return response()->json([
                    'message' => empty($validated['supervisor_password'])
                        ? 'A supervisor must approve this check-out with their own email and password.'
                        : 'Not approved: the email or password is wrong, or that account is not an active supervisor.',
                ], 422);
            }
        }

        $leavingWithWaybill = (bool) ($validated['leaving_with_waybill'] ?? false);
        $outgoingWaybill = $leavingWithWaybill
            ? array_filter($validated['waybill_details'] ?? [], fn ($value) => $value !== null)
            : [];

        $discrepancyCount = 0;
        $hasDiscrepancies = false;

        DB::transaction(function () use ($visit, $items, $validated, $checkerId, $approver, $leavingWithWaybill, $outgoingWaybill, &$discrepancyCount, &$hasDiscrepancies) {
            if ($items->isNotEmpty()) {
                foreach ($items as $item) {
                    $note = $item['has_discrepancy'] ? ($item['discrepancy_note'] ?? null) : null;

                    GoodsItem::where('id', $item['id'])->update([
                        'has_discrepancy' => $item['has_discrepancy'],
                        'discrepancy_note' => $note,
                    ]);
                }
            }

            $discrepancyCount = $visit->goods_items()
                ->where('has_discrepancy', true)
                ->count();
            $hasDiscrepancies = $discrepancyCount > 0;

            $visit->update([
                'goods_verified' => $validated['goods_verified'],
                'weight_checked' => $validated['weight_checked'],
                'photo_documented' => $validated['photo_documented'],
                'has_discrepancies' => $hasDiscrepancies,
                'discrepancy_approved_by' => $approver?->id,
                'leaving_with_waybill' => $leavingWithWaybill,
                'waybill_details' => $outgoingWaybill ?: null,
                'notes' => $validated['notes'] ?? null,
                'checked_out_at' => now(),
                'checked_out_by' => $checkerId,
                'status' => 'checked_out',
            ]);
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

        $visit->load('vehicle', 'driver', 'goods_items', 'checkedInBy', 'checkedOutBy');
        broadcast(new RequestCreated($visit))->toOthers();

        return response()->json([
            'message' => 'Vehicle checked out successfully',
            'visit' => new VisitResource($visit),
        ]);
    }

    /**
     * Who is approving the discrepancy: the signed-in user if they are a supervisor or
     * admin, otherwise the supervisor whose login was entered. Null if neither.
     */
    private function discrepancyApprover(Request $request, array $validated): ?User
    {
        if ($request->user()->canApproveDiscrepancies()) {
            return $request->user();
        }

        if (empty($validated['supervisor_email']) || empty($validated['supervisor_password'])) {
            return null;
        }

        $supervisor = CredentialCheck::user(
            $validated['supervisor_email'],
            $validated['supervisor_password'],
            $request->ip()
        );

        return $supervisor?->canApproveDiscrepancies() ? $supervisor : null;
    }

    private function buildDiscrepancyMessage(Visit $visit, int $count): string
    {
        $plate = optional($visit->vehicle)->plate_number;
        $itemLabel = $count === 1 ? 'item' : 'items';

        return $plate
            ? "Goods discrepancy reported for vehicle {$plate} ({$count} {$itemLabel})"
            : "Goods discrepancy reported for visit {$visit->id} ({$count} {$itemLabel})";
    }

    /**
     * Get currently checked-in vehicles
     */
    public function getCheckedInVehicles()
    {
        $visits = Visit::with(['vehicle', 'driver', 'goods_items', 'checkedInBy', 'checkedOutBy'])
            ->where('visit_type', 'vehicles')
            ->where('status', 'checked_in')
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'checked_in_vehicles' => VisitResource::collection($visits),
        ]);
    }

    /**
     * Get all vehicle check-ins (history)
     */
    public function getAllCheckinVehicles()
    {
        $visits = Visit::with(['vehicle', 'driver', 'goods_items', 'checkedInBy', 'checkedOutBy'])
            ->where('visit_type', 'vehicles')
            ->where('status', 'checked_in')
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => VisitResource::collection($visits),
        ]);
    }
}
