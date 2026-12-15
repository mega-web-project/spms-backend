<?php

namespace App\Http\Controllers\Api\V1\Security;

use App\Http\Controllers\Controller;
use App\Models\Inspection;
use App\Models\InspectionLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class InspectionController extends Controller
{
    public function history(Request $request)
    {
        $validated = $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
            'days' => 'nullable|integer|min:1|max:365',
            'condition' => 'nullable|string|max:100',
            'location_id' => 'nullable|integer|exists:inspection_locations,id',
        ]);

        $query = Inspection::with(['location:id,name', 'inspector:id,full_name'])
            ->latest('inspected_at');

        if (!empty($validated['days'])) {
            $query->where('inspected_at', '>=', now()->subDays((int) $validated['days']));
        }
        if (!empty($validated['from'])) {
            $query->whereDate('inspected_at', '>=', $validated['from']);
        }
        if (!empty($validated['to'])) {
            $query->whereDate('inspected_at', '<=', $validated['to']);
        }
        if (!empty($validated['condition'])) {
            $query->where('condition', $validated['condition']);
        }
        if (!empty($validated['location_id'])) {
            $query->where('inspection_location_id', $validated['location_id']);
        }

        $items = $query->get();

        $records = $items->map(function ($item) {
            return [
                'id' => $item->id,
                'inspected_at' => $item->inspected_at,
                'condition' => $item->condition,
                'remarks' => $item->remarks,
                'image_url' => $item->image_url ?? null,
                'inspected_by' => $item->inspected_by,
                'inspected_by_name' => $item->inspector?->full_name,
                'location' => [
                    'id' => $item->location?->id,
                    'name' => $item->location?->name,
                ],
            ];
        });

        $conditionStats = $items
            ->groupBy(fn ($item) => strtolower((string) $item->condition))
            ->map(fn ($group, $condition) => [
                'condition' => $condition,
                'count' => $group->count(),
            ])
            ->values();

        $locationStats = $items
            ->groupBy(fn ($item) => $item->location?->name ?? 'Unknown')
            ->map(fn ($group, $location) => [
                'location' => $location,
                'count' => $group->count(),
            ])
            ->values();

        $imageCount = $items->filter(fn ($item) => !empty($item->image_url))->count();

        return response()->json([
            'filters' => [
                'from' => $validated['from'] ?? null,
                'to' => $validated['to'] ?? null,
                'days' => $validated['days'] ?? null,
                'condition' => $validated['condition'] ?? null,
                'location_id' => $validated['location_id'] ?? null,
            ],
            'total' => $records->count(),
            'stats' => [
                'total_inspections' => $items->count(),
                'with_images' => $imageCount,
                'without_images' => $items->count() - $imageCount,
                'condition_distribution' => $conditionStats,
                'location_distribution' => $locationStats,
            ],
            'records' => $records,
        ]);
    }

    public function locations()
    {
        $locations = InspectionLocation::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'count' => $locations->count(),
            'data' => $locations,
        ]);
    }

    public function storeLocation(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:inspection_locations,name',
        ]);

        $location = InspectionLocation::create($validated);

        return response()->json([
            'message' => 'Inspection location created successfully.',
            'location' => [
                'id' => $location->id,
                'name' => $location->name,
            ],
        ], 201);
    }

    public function qr(InspectionLocation $location)
    {
        $baseUrl = config('app.frontend_url') ?: config('app.url');
        $scanUrl = rtrim((string) $baseUrl, '/') . "/inspection/scan/{$location->id}";
        $apiScanUrl = url("/api/v1/inspection/scan/{$location->id}");
        $qrImageUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=' . urlencode($scanUrl);

        return response()->json([
            'location' => [
                'id' => $location->id,
                'name' => $location->name,
            ],
            'scan_url' => $scanUrl,
            'api_scan_url' => $apiScanUrl,
            'qr_image_url' => $qrImageUrl,
        ]);
    }

   public function scan(InspectionLocation $location)
{
    Log::info('Inspection scan endpoint hit', [
        'location_id' => $location->id,
        'location_name' => $location->name,
        'time' => now()->toDateTimeString(),
        'ip' => request()->ip(),
        'user_agent' => request()->userAgent(),
    ]);

    return response()->json([
        'current_time' => now()->toDateTimeString(),
        'location' => [
            'id' => $location->id,
            'name' => $location->name,
        ],
        'form_fields' => [
            'condition',
            'remarks',
            'image',
        ],
    ]);
}

    public function submit(Request $request, InspectionLocation $location)
    {
        $validated = $request->validate([
            'condition' => 'required|string|max:100',
            'remarks' => 'nullable|string',
            'inspected_at' => 'nullable|date',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
        ]);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('inspection-images', 's3');
            Storage::disk('s3')->setVisibility($imagePath, 'public');
        }

        $inspection = Inspection::create([
            'inspection_location_id' => $location->id,
            'inspected_at' => $validated['inspected_at'] ?? now(),
            'condition' => $validated['condition'],
            'remarks' => $validated['remarks'] ?? null,
            'image' => $imagePath,
            'inspected_by' => auth('sanctum')->id() ?? auth()->id() ?? $request->user()?->id,
        ]);

        $inspection->load('inspector');

        return response()->json([
            'message' => 'Inspection submitted successfully.',
            'inspection' => [
                'id' => $inspection->id,
                'location' => [
                    'id' => $location->id,
                    'name' => $location->name,
                ],
                'inspected_at' => $inspection->inspected_at,
                'condition' => $inspection->condition,
                'remarks' => $inspection->remarks,
                'image_url' => $inspection->image_url,
                'inspected_by' => $inspection->inspected_by,
                'inspected_by_name' => $inspection->inspector?->full_name,
            ],
        ], 201);
    }
}
