<?php

namespace App\Http\Controllers\Api\V1\Security;

use App\Http\Controllers\Controller;
use App\Http\Resources\AlertResource;
use App\Models\Alert;
use App\Models\Inspection;
use App\Models\VehicleMovement;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class AlertsController extends Controller
{
    public function index(Request $request)
    {
        $query = Alert::query()->latest();

        if ($request->filled('resolved')) {
            $resolved = filter_var($request->query('resolved'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if (!is_null($resolved)) {
                $query->where('resolved', $resolved);
            }
        }

        if ($request->filled('type')) {
            $query->where('type', $request->query('type'));
        }

        if ($request->filled('severity')) {
            $query->where('severity', $request->query('severity'));
        }

        if ($request->filled('entity_type')) {
            $query->where('entity_type', $request->query('entity_type'));
        }

        if ($request->filled('entity_id')) {
            $query->where('entity_id', $request->query('entity_id'));
        }

        $alerts = $query->get();

        return response()->json([
            'total' => $alerts->count(),
            'records' => AlertResource::collection($alerts),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|string',
            'severity' => 'required|string',
            'message' => 'required|string',
            'entity_type' => 'nullable|string',
            'entity_id' => 'nullable|integer',
        ]);

        $alert = Alert::createIfNotExists([
            'type' => $validated['type'],
            'severity' => $validated['severity'],
            'message' => $validated['message'],
            'entity_type' => $validated['entity_type'] ?? null,
            'entity_id' => $validated['entity_id'] ?? null,
            'resolved' => false,
        ]);

        return response()->json([
            'message' => 'Alert created',
            'alert' => new AlertResource($alert),
        ], 201);
    }

    public function resolve($id)
    {
        $alert = Alert::findOrFail($id);

        $alert->update([
            'resolved' => true,
            'resolved_at' => now(),
        ]);

        return response()->json([
            'message' => 'Alert resolved',
            'alert' => new AlertResource($alert),
        ]);
    }

    public function systemLogs(Request $request)
    {
        $validated = $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
            'limit' => 'nullable|integer|min:1|max:1000',
        ]);

        $limit = (int) ($validated['limit'] ?? 300);

        $visitLogs = $this->buildVisitLogs($validated);
        $inspectionLogs = $this->buildInspectionLogs($validated);
        $alertLogs = $this->buildAlertLogs($validated);
        $movementLogs = $this->buildMovementLogs($validated);

        $records = collect()
            ->merge($visitLogs)
            ->merge($inspectionLogs)
            ->merge($alertLogs)
            ->merge($movementLogs)
            ->sortByDesc('created_at')
            ->take($limit)
            ->values();

        return response()->json([
            'total' => $records->count(),
            'records' => $records,
        ]);
    }

    private function buildVisitLogs(array $validated): Collection
    {
        $query = Visit::with([
            'checkedInBy:id,full_name',
            'checkedOutBy:id,full_name',
            'vehicle:id,plate_number',
            'visitor:id,full_name',
        ]);

        if (!empty($validated['from'])) {
            $query->where(function ($q) use ($validated) {
                $q->whereDate('checked_in_at', '>=', $validated['from'])
                    ->orWhereDate('checked_out_at', '>=', $validated['from']);
            });
        }

        if (!empty($validated['to'])) {
            $query->where(function ($q) use ($validated) {
                $q->whereDate('checked_in_at', '<=', $validated['to'])
                    ->orWhereDate('checked_out_at', '<=', $validated['to']);
            });
        }

        $visits = $query->get();

        return $visits->flatMap(function (Visit $visit) {
            $entityLabel = $visit->visit_type === 'vehicles'
                ? ('vehicle ' . ($visit->vehicle?->plate_number ?? ('#' . $visit->id)))
                : ('visitor ' . ($visit->visitor?->full_name ?? ('#' . $visit->id)));

            $rows = [];

            if (!empty($visit->checked_in_at)) {
                $rows[] = [
                    'id' => "visit-checkin-{$visit->id}",
                    'user_name' => $visit->checkedInBy?->full_name ?? 'Unknown User',
                    'action' => 'check_in',
                    'module' => 'visit',
                    'description' => "Checked in {$entityLabel}",
                    'ip_address' => null,
                    'created_at' => $visit->checked_in_at,
                ];
            }

            if (!empty($visit->checked_out_at)) {
                $rows[] = [
                    'id' => "visit-checkout-{$visit->id}",
                    'user_name' => $visit->checkedOutBy?->full_name ?? 'Unknown User',
                    'action' => 'check_out',
                    'module' => 'visit',
                    'description' => "Checked out {$entityLabel}",
                    'ip_address' => null,
                    'created_at' => $visit->checked_out_at,
                ];
            }

            return $rows;
        });
    }

    private function buildInspectionLogs(array $validated): Collection
    {
        $query = Inspection::with(['inspector:id,full_name', 'location:id,name']);

        if (!empty($validated['from'])) {
            $query->whereDate('inspected_at', '>=', $validated['from']);
        }

        if (!empty($validated['to'])) {
            $query->whereDate('inspected_at', '<=', $validated['to']);
        }

        return $query->get()->map(function (Inspection $inspection) {
            $location = $inspection->location?->name ?? 'Unknown Location';

            return [
                'id' => "inspection-{$inspection->id}",
                'user_name' => $inspection->inspector?->full_name ?? 'Unknown User',
                'action' => 'inspection_submit',
                'module' => 'inspection',
                'description' => "Submitted inspection at {$location} ({$inspection->condition})",
                'ip_address' => null,
                'created_at' => $inspection->inspected_at ?? $inspection->created_at,
            ];
        });
    }

    private function buildMovementLogs(array $validated): Collection
    {
        $inPeriod = fn (string $column) => VehicleMovement::with(['vehicle', 'departureVerifier', 'returnVerifier'])
            ->whereNotNull($column)
            ->when($validated['from'] ?? null, fn ($query, $from) => $query->whereDate($column, '>=', $from))
            ->when($validated['to'] ?? null, fn ($query, $to) => $query->whereDate($column, '<=', $to))
            ->get();

        $row = fn (VehicleMovement $trip, string $action, string $verb, $user, $time) => [
            'id' => "movement-{$action}-{$trip->id}",
            'user_name' => $user?->full_name ?? 'Unknown User',
            'action' => $action,
            'module' => 'movement',
            'description' => "{$verb} company vehicle {$trip->vehicle?->plate_number} ({$trip->chit_number})",
            'ip_address' => null,
            'created_at' => $time,
        ];

        return $inPeriod('departed_at')
            ->map(fn ($trip) => $row($trip, 'movement_out', 'Logged out', $trip->departureVerifier, $trip->departed_at))
            ->toBase()
            ->merge($inPeriod('returned_at')
                ->map(fn ($trip) => $row($trip, 'movement_return', 'Logged return of', $trip->returnVerifier, $trip->returned_at)));
    }

    private function buildAlertLogs(array $validated): Collection
    {
        $query = Alert::query();

        if (!empty($validated['from'])) {
            $query->whereDate('created_at', '>=', $validated['from']);
        }

        if (!empty($validated['to'])) {
            $query->whereDate('created_at', '<=', $validated['to']);
        }

        $alerts = $query->get();

        return $alerts->flatMap(function (Alert $alert) {
            $rows = [[
                'id' => "alert-created-{$alert->id}",
                'user_name' => 'System',
                'action' => 'alert_created',
                'module' => 'alerts',
                'description' => $alert->message,
                'ip_address' => null,
                'created_at' => $alert->created_at,
            ]];

            if ($alert->resolved && !empty($alert->resolved_at)) {
                $rows[] = [
                    'id' => "alert-resolved-{$alert->id}",
                    'user_name' => 'System',
                    'action' => 'alert_resolved',
                    'module' => 'alerts',
                    'description' => $alert->message,
                    'ip_address' => null,
                    'created_at' => $alert->resolved_at,
                ];
            }

            return $rows;
        });
    }
}




