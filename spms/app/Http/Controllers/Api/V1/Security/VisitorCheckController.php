<?php

namespace App\Http\Controllers\Api\V1\Security;

use App\Http\Controllers\Controller;
use App\Models\Visitors;
use App\Models\Visit;
use App\Support\PrivatePhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Events\RequestCreated;
use App\Http\Resources\VisitResource;

class VisitorCheckController extends Controller
{
    // Visitor check-in

public function checkIn(Request $request)
{
    $request->validate([
        'visitor_id' => 'nullable|exists:visitors,id',
        'full_name' => 'required|string|max:255',
        'ID_number' => 'nullable|string|max:50',
        'phone_number' => 'required|string|max:20',
        'company' => 'nullable|string|max:255',
        'purpose' => 'required|string|max:255',
        'person_to_visit' => 'required|string|max:255',
        'department' => 'nullable|string|max:255',
        'additional_notes' => 'nullable|string',
        'members' => 'nullable|array',
        'members.*.name' => 'required_with:members|string|max:255',
        'members.*.phone_number' => 'required_with:members|string|max:20',
        'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
    ]);

    DB::beginTransaction();

    try {
        $checkerId = auth('sanctum')->id() ?? auth()->id() ?? $request->user()?->id;
        if (!$checkerId) {
            Log::warning('Visitor check-in without authenticated user', [
                'path' => $request->path(),
                'ip' => $request->ip(),
            ]);
        }

        // =========================
        // UPLOAD IMAGE TO S3
        // =========================
        $imagePath = null;

        if ($request->hasFile('image')) {
            $imagePath = PrivatePhoto::store($request->file('image'), 'visitors');
        }

        // =========================
        // FIND OR CREATE VISITOR
        // =========================
        if (!empty($request->visitor_id)) {
            $visitor = Visitors::findOrFail($request->visitor_id);
        } else {
            $visitor = $this->findReturningVisitor($request);

            if (!$visitor) {
                $visitor = Visitors::create([
                    'full_name' => $request->full_name,
                    'ID_number' => $request->ID_number,
                    'phone_number' => $request->phone_number,
                    'company' => $request->company ?? null,
                    'members' => $request->members ?? null,
                    'image' => $imagePath,
                ]);
            }
        }

        // =========================
        // PREVENT DOUBLE CHECK-IN
        // =========================
        $existingVisit = Visit::where('visitor_id', $visitor->id)
            ->where('status', 'checked_in')
            ->first();

        if ($existingVisit) {
            DB::rollBack();

            return response()->json([
                'message' => 'Visitor is already checked in.'
            ], 400);
        }

        // =========================
        // UPDATE VISITOR SNAPSHOT
        // =========================
        $membersSnapshot = null;

        if ($request->has('members')) {

            $membersSnapshot = $request->members;

            $visitor->members = $request->members;

            if ($imagePath) {
                $visitor->image = $imagePath;
            }

            $visitor->save();

        } elseif (!empty($visitor->members)) {

            $membersSnapshot = $visitor->members;
        }

        if ($imagePath && !$request->has('members')) {
            $visitor->image = $imagePath;
            $visitor->save();
        }

        // =========================
        // CREATE VISIT
        // =========================
        $visit = Visit::create([
            'visit_type' => 'visitors',
            'visitor_id' => $visitor->id,
            'purpose' => $request->purpose,
            'person_to_visit' => $request->person_to_visit,
            'department' => $request->department ?? null,
            'additional_notes' => $request->additional_notes ?? null,
            'members' => $membersSnapshot,
            'checked_in_at' => now(),
            'checked_in_by' => $checkerId,
            'status' => 'checked_in',
        ]);

        DB::commit();

    } catch (\Throwable $e) {
        DB::rollBack();
        throw $e;
    }

    $visit->load('visitor', 'checkedInBy', 'checkedOutBy');

    return response()->json([
        'message' => 'Visitor checked in successfully.',
        'visit' => array_merge($visit->toArray(), [
            'checked_in_by_name' => $visit->checkedInBy?->full_name,
            'checked_out_by_name' => $visit->checkedOutBy?->full_name,
        ]),
    ], 201);
}




    // Visitor check-out
    public function checkOut(Request $request, $visitId)
    {
        $validated = $request->validate([
            'notes' => 'nullable|string',
        ]);

        $checkerId = auth('sanctum')->id() ?? auth()->id() ?? $request->user()?->id;
        if (!$checkerId) {
            Log::warning('Visitor check-out without authenticated user', [
                'visit_id' => $visitId,
                'path' => $request->path(),
                'ip' => $request->ip(),
            ]);
        }

        $visit = Visit::findOrFail($visitId);

        // Vehicles have their own check-out, which records the goods checks
        if ($visit->visit_type === 'vehicles') {
            return response()->json([
                'message' => 'This is a vehicle visit. Use vehicle check-out.',
            ], 422);
        }

        if ($visit->checked_out_at) {
            return response()->json([
                'message' => 'Visitor already checked out',
            ], 400);
        }

        $visit->update([
            'checked_out_at' => now(),
            'checked_out_by' => $checkerId,
            'status' => 'checked_out',
            'notes' => $validated['notes'] ?? null,
        ]);

        $visit->load('visitor', 'checkedInBy', 'checkedOutBy');
        // broadcast(new RequestCreated($visit))->toOthers();

        return response()->json([
            'message' => 'Visitor checked out successfully',
            'visit' => array_merge((new VisitResource($visit))->resolve($request), [
                'checked_in_by_name' => $visit->checkedInBy?->full_name,
                'checked_out_by_name' => $visit->checkedOutBy?->full_name,
            ]),
        ]);
    }

    /**
     * Find an earlier record for the same person, or null to create a new one.
     *
     * With an ID number, only that ID counts. Without one, both name and phone must
     * match, so people without an ID are never mixed up with each other.
     */
    private function findReturningVisitor(Request $request): ?Visitors
    {
        if ($request->filled('ID_number')) {
            return Visitors::where('ID_number', $request->ID_number)->first();
        }

        return Visitors::where('phone_number', $request->phone_number)
            ->whereRaw('LOWER(full_name) = ?', [mb_strtolower($request->full_name)])
            ->latest('id')
            ->first();
    }

    //get checked in visitors
    public function getCheckedInVisitors()
{
    // Get visits that are currently checked in, with visitor info
    $checkedInVisitors = Visit::with(['visitor', 'checkedInBy', 'checkedOutBy']) // eager load visitor
        ->where('visit_type', 'visitors')
        ->where('status', 'checked_in') // or whereNull('checked_out_at')
        ->latest('checked_in_at')
        ->get();

    // Map into a clean structure
    $data = $checkedInVisitors->map(function ($visit) {
        return [
            'visit_id' => $visit->id,
            'purpose' => $visit->purpose,
            'department' => $visit->department,
            'person_to_visit' => $visit->person_to_visit,
            'checked_in_at' => $visit->checked_in_at,
            'checked_in_by' => $visit->checked_in_by,
            'checked_out_by' => $visit->checked_out_by,
            'checked_in_by' => $visit->checkedInBy?->full_name,
            'checked_out_by' => $visit->checkedOutBy?->full_name,
            'checked_in_by_user' => $visit->checkedInBy ? [
                'id' => $visit->checkedInBy->id,
                'full_name' => $visit->checkedInBy->full_name,
                'email' => $visit->checkedInBy->email,
            ] : null,
            'status' => $visit->status,
            'members' => $visit->members,
            'visitor' => [
                'id' => $visit->visitor->id,
                'full_name' => $visit->visitor->full_name,
                'ID_number' => $visit->visitor->ID_number,
                'phone_number' => $visit->visitor->phone_number,
                'company' => $visit->visitor->company,
                'image_url' => $visit->visitor->image_url,
            ]
        ];
    });

    return response()->json([
        'count' => $data->count(),
        'data' => $data,
    ]);
}

}
