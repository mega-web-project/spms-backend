<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Setting;
use App\Models\VehicleMovement;
use App\Models\Visit;
use App\Models\Alert;
use Carbon\Carbon;

class ScanOverstayAlerts extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'alerts:scan-overstay';

    /**
     * The console command description.
     */
    protected $description = 'Create alerts for visits that overstay and company vehicles that are late back.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $threshold = Carbon::now()->subHours(config('app.overstay_hours'));

        $visits = Visit::with('vehicle')
            ->where('status', 'checked_in')
            ->whereNull('checked_out_at')
            ->where('checked_in_at', '<=', $threshold)
            // Company vehicles belong on site
            ->whereDoesntHave('vehicle', fn ($vehicle) => $vehicle->where('is_company_vehicle', true))
            ->get();

        $created = 0;

        foreach ($visits as $visit) {
            $entityType = $visit->vehicle_id ? 'vehicle' : 'visit';
            $entityId = $visit->vehicle_id ?? $visit->id;
            $plate = optional($visit->vehicle)->plate_number;
            $message = $plate
                ? "Vehicle {$plate} has exceeded the expected stay duration"
                : "Visit {$visit->id} has exceeded the expected stay duration";

            $alert = Alert::createIfNotExists([
                'type' => 'overstay',
                'severity' => 'high',
                'message' => $message,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'resolved' => false,
            ]);

            if ($alert->wasRecentlyCreated) {
                $created++;
            }
        }

        $lateTrips = VehicleMovement::out()
            ->with('vehicle')
            ->where('planned_return_at', '<=', now()->subMinutes(Setting::lateReturnMinutes()))
            ->get();

        foreach ($lateTrips as $trip) {
            $alert = Alert::createIfNotExists([
                'type' => 'late_return',
                'severity' => 'high',
                'message' => "Company vehicle {$trip->vehicle?->plate_number} is late back from {$trip->destination} ({$trip->chit_number})",
                'entity_type' => 'vehicle',
                'entity_id' => $trip->vehicle_id,
                'resolved' => false,
            ]);

            if ($alert->wasRecentlyCreated) {
                $created++;
            }
        }

        $this->info("Overstay scan complete. Created {$created} alerts.");

        return Command::SUCCESS;
    }
}
