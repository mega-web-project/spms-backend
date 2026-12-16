<?php

namespace App\Http\Controllers\Api\V1\Logistics;

use App\Http\Controllers\Controller;
use App\Http\Resources\VehicleMovementResource;
use App\Mail\VehicleMovementMail;
use App\Models\Alert;
use App\Models\Drivers;
use App\Models\User;
use App\Models\VehicleMovement;
use App\Models\Vehicles;
use App\Models\Visit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

use function Illuminate\Support\defer;

/**
 * Vehicle Movement Authorisation Chits. Anyone can request a trip without signing in, logistics
 * authorises it with a vehicle and driver, and the gate or logistics logs it out and back in.
 * Who may call what is set in routes/api.php.
 */
class VehicleMovementController extends Controller
{
    private const RELATIONS = ['requester', 'decider', 'departureVerifier', 'returnVerifier', 'vehicle', 'driver'];

    /** Lets someone who picks "now" take a few minutes to fill in the form. */
    private const START_GRACE_MINUTES = 15;

    private const PHONE_RULES = ['string', 'max:30', 'regex:/^[0-9+()\s\/.-]{7,}$/'];

    public function index(Request $request)
    {
        $validated = $request->validate([
            'status' => 'nullable|array',
            'status.*' => Rule::in(VehicleMovement::STATUSES),
            'search' => 'nullable|string|max:100',
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
            'per_page' => 'nullable|integer|min:1|max:1000',
        ]);

        $query = $this->visibleTo($request->user())->with(self::RELATIONS);

        if (! empty($validated['status'])) {
            $query->whereIn('status', $validated['status']);
        }
        if (! empty($validated['from'])) {
            $query->where('planned_departure_at', '>=', $this->moment($validated['from']));
        }
        if (! empty($validated['to'])) {
            $query->where('planned_departure_at', '<=', $this->moment($validated['to']));
        }
        if (filled($validated['search'] ?? null)) {
            $this->search($query, $validated['search']);
        }

        // What is waiting comes first by time; finished trips are newest first
        $isOpenList = ! empty($validated['status']) && ! array_diff($validated['status'], ['pending', 'approved', 'out']);
        $query->orderBy('planned_departure_at', $isOpenList ? 'asc' : 'desc')->orderBy('id', 'desc');

        $counts = $this->visibleTo($request->user())
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return VehicleMovementResource::collection($query->paginate($validated['per_page'] ?? 25))
            ->additional(['counts' => collect(VehicleMovement::STATUSES)->mapWithKeys(
                fn (string $status) => [$status => (int) ($counts[$status] ?? 0)]
            )]);
    }

    public function show(Request $request, int $id)
    {
        return (new VehicleMovementResource(
            $this->visibleTo($request->user())->with(self::RELATIONS)->findOrFail($id)
        ))->withSignature();
    }

    /**
     * A request from someone who is not signed in. They get the chit number, which they can
     * follow the request with: see track().
     */
    public function submitRequest(Request $request)
    {
        $movement = VehicleMovement::create($this->validatedRequest($request, [
            'requester_name' => 'required|string|max:255',
            'requester_email' => 'required|string|email|max:255',
        ]));

        $this->emailLogistics($movement, 'requested');

        return response()->json(['message' => 'Request sent to logistics.', 'chit_number' => $movement->chit_number], 201);
    }

    /**
     * How far a chit has got, for anyone with its number. Numbers get forwarded and left on desks:
     * never add names, contact details, passengers, goods or anyone's notes here.
     */
    public function track(Request $request)
    {
        $validated = $request->validate(['chit_number' => 'required|string|max:30']);

        $number = VehicleMovement::readChitNumber($validated['chit_number']);

        if ($number && VehicleMovement::isGuessable($number)) {
            // The same answer whether or not the chit exists
            return response()->json(['message' => "Older chits with a short number, like VM-00012, can't be tracked here. Ask logistics about them."], 404);
        }

        $movement = $number ? VehicleMovement::with('vehicle')->firstWhere('chit_number', $number) : null;

        if (! $movement) {
            return response()->json(['message' => 'No request has this chit number. Check the number and try again.'], 404);
        }

        return response()->json($movement->only([
            'chit_number', 'status', 'destination', 'planned_departure_at', 'planned_return_at',
            'created_at', 'decided_at', 'departed_at', 'returned_at',
        ]) + ['plate_number' => $movement->vehicle?->plate_number]);
    }

    /** A chit that logistics issues itself, without a request. */
    public function store(Request $request)
    {
        $user = $request->user();
        $details = ['requested_by' => $user->id] + $this->validatedRequest($request, $this->assignmentRules($request));

        $movement = DB::transaction(function () use ($details, $user) {
            $details = $this->withStaffDriver($details);
            $this->reserve($details);

            return VehicleMovement::create($details + $this->decision('approved', $user));
        });

        return $this->respond($movement, 'Chit issued.', 201);
    }

    /** Company vehicles and drivers, and whether each is free between two times. */
    public function options(Request $request)
    {
        $validated = $request->validate(['ignore' => 'nullable|integer'] + $this->timeRules('required', mayBePast: true));
        $this->normaliseTimes($validated);

        $busy = VehicleMovement::busyBetween($validated['planned_departure_at'], $validated['planned_return_at'])
            ->when($validated['ignore'] ?? null, fn ($query, $id) => $query->whereKeyNot($id))
            ->get();

        return response()->json([
            'vehicles' => Vehicles::where('is_company_vehicle', true)->orderBy('plate_number')->get()
                ->map(fn (Vehicles $vehicle) => $vehicle->only(['id', 'plate_number', 'vehicle_type', 'make', 'model', 'driver_id'])
                    + ['busy_on' => $busy->firstWhere('vehicle_id', $vehicle->id)?->chit_number]),
            'drivers' => Drivers::where('is_company_driver', true)->orderBy('full_name')->get()
                ->map(fn (Drivers $driver) => $driver->only(['id', 'full_name', 'phone'])
                    + ['busy_on' => $busy->firstWhere('driver_id', $driver->id)?->chit_number]),
        ]);
    }

    /** Authorises a request, or changes the vehicle, driver or times of an authorised one. */
    public function approve(Request $request, int $id)
    {
        $validated = $request->validate(
            ['decision_note' => 'nullable|string|max:1000'] + $this->assignmentRules($request) + $this->timeRules('sometimes|required')
        );
        $this->normaliseTimes($validated);

        $movement = $this->change($id, ['pending', 'approved'], function (VehicleMovement $movement) use ($validated, $request) {
            $details = $validated + $movement->only(['planned_departure_at', 'planned_return_at']);

            if ($details['planned_return_at']->lte($details['planned_departure_at'])) {
                $this->refuse('planned_return_at', 'The return time must be after the leaving time.');
            }
            if ($details['planned_return_at']->isPast()) {
                $this->refuse('planned_return_at', 'The return time has already passed. Set new times first.');
            }

            $details = $this->withStaffDriver($details);
            $this->reserve($details, $movement->id);

            return $details + $this->decision('approved', $request->user());
        });

        $this->emailRequester($movement, 'approved', except: $request->user());

        return $this->respond($movement, 'Trip authorised.');
    }

    public function decline(Request $request, int $id)
    {
        $validated = $request->validate(['decision_note' => 'required|string|max:1000'], [
            'decision_note.required' => 'Give a reason, so the requester knows why.',
        ]);

        $movement = $this->change($id, ['pending'], fn () => $validated + $this->decision('declined', $request->user()));

        $this->emailRequester($movement, 'declined', except: $request->user());

        return $this->respond($movement, 'Request declined.');
    }

    public function cancel(Request $request, int $id)
    {
        $user = $request->user();
        $movement = $this->change($id, ['pending', 'approved'], fn () => ['status' => 'cancelled']);

        if ($movement->requested_by === $user->id) {
            $this->emailLogistics($movement, 'cancelled', except: $user);
        } else {
            $this->emailRequester($movement, 'cancelled', except: $user);
        }

        return $this->respond($movement, 'Trip cancelled.');
    }

    /** The gate or logistics logs the vehicle out. */
    public function depart(Request $request, int $id)
    {
        $validated = $request->validate([
            'carrying_goods' => 'required|boolean',

            // Same details as the way bill at vehicle check-out
            'waybill_details' => 'nullable|array',
            'waybill_details.way_bill_number' => 'nullable|required_if:carrying_goods,true,1|string|max:100',
            'waybill_details.company' => 'nullable|string|max:255',
            'waybill_details.item' => 'nullable|string|max:255',
            'waybill_details.description' => 'nullable|string|max:1000',
            'waybill_details.quantity' => 'nullable|numeric|min:0',
            'waybill_details.units' => 'nullable|string|max:50',
            'waybill_details.remarks' => 'nullable|string|max:1000',
            'waybill_details.from' => 'nullable|string|max:255',
            'waybill_details.destination' => 'nullable|string|max:255',
        ], [
            'waybill_details.way_bill_number.required_if' => 'Enter the way bill number for the goods.',
        ]);

        $movement = $this->change($id, ['approved'], function (VehicleMovement $movement) use ($validated, $request) {
            if ($movement->planned_return_at->isPast()) {
                $this->refuse('status', 'This chit has expired. Ask logistics to set new times.');
            }

            Vehicles::withTrashed()->lockForUpdate()->find($movement->vehicle_id);
            Drivers::withTrashed()->lockForUpdate()->find($movement->driver_id);

            if ($other = VehicleMovement::out()->where('vehicle_id', $movement->vehicle_id)->first()) {
                $this->refuse('vehicle_id', "This vehicle is still out on {$other->chit_number}. Log its return first.");
            }
            if ($other = VehicleMovement::out()->where('driver_id', $movement->driver_id)->first()) {
                $this->refuse('driver_id', "This driver is still out on {$other->chit_number}. Log the return first.");
            }
            if (Visit::where('vehicle_id', $movement->vehicle_id)->where('status', 'checked_in')->exists()) {
                $this->refuse('vehicle_id', 'This vehicle still has an open check-in. The gate must finish it under Check-Out first, so its goods are checked.');
            }

            return [
                'status' => 'out',
                'departed_at' => now(),
                'departure_verified_by' => $request->user()->id,
                'carrying_goods' => $validated['carrying_goods'],
                'waybill_details' => $validated['carrying_goods']
                    ? array_filter($validated['waybill_details'] ?? [], fn ($value) => filled($value))
                    : null,
            ];
        });

        return $this->respond($movement, 'Departure logged.');
    }

    /** The gate or logistics logs the vehicle back in. */
    public function returned(Request $request, int $id)
    {
        $validated = $request->validate(['return_note' => 'nullable|string|max:1000']);

        $movement = $this->change($id, ['out'], function (VehicleMovement $movement) use ($validated, $request) {
            Alert::active()
                ->where('type', 'late_return')
                ->where('entity_type', 'vehicle')
                ->where('entity_id', $movement->vehicle_id)
                ->update(['resolved' => true, 'resolved_at' => now()]);

            return $validated + [
                'status' => 'returned',
                'returned_at' => now(),
                'return_verified_by' => $request->user()->id,
            ];
        });

        return $this->respond($movement, 'Return logged.');
    }

    /** Logistics sees every request. The gate only sees trips that logistics has authorised. */
    private function visibleTo(User $user)
    {
        return VehicleMovement::query()
            ->when(! $user->canManageFleet(), fn ($query) => $query->whereIn('status', ['approved', 'out', 'returned']));
    }

    private function search($query, string $search): void
    {
        $like = '%'.mb_strtolower(trim($search)).'%';
        $number = VehicleMovement::readChitNumber($search);

        $query->where(fn ($q) => $q
            ->whereRaw('LOWER(destination) LIKE ?', [$like])
            ->orWhereRaw('LOWER(requester_name) LIKE ?', [$like])
            // Chits that logistics issued itself have the name on the account
            ->orWhereHas('requester', fn ($account) => $account->whereRaw('LOWER(full_name) LIKE ?', [$like]))
            ->orWhereHas('vehicle', fn ($vehicle) => $vehicle->whereRaw('LOWER(plate_number) LIKE ?', [$like]))
            ->orWhereHas('driver', fn ($driver) => $driver->whereRaw('LOWER(full_name) LIKE ?', [$like]))
            ->when($number, fn ($q) => $q->orWhere('chit_number', $number)));
    }

    /**
     * Applies a change if the chit is still in one of the given states. The row is locked,
     * so two people acting at once cannot both succeed.
     */
    private function change(int $id, array $from, Closure $changes): VehicleMovement
    {
        return DB::transaction(function () use ($id, $from, $changes) {
            $movement = VehicleMovement::lockForUpdate()->findOrFail($id);

            if (! in_array($movement->status, $from, true)) {
                $this->refuse('status', "This can't be done now: {$movement->chit_number} is already {$movement->status}.");
            }

            $movement->update($changes($movement));

            return $movement;
        });
    }

    /** Checks the vehicle and driver are the company's and free. Call inside a transaction. */
    private function reserve(array $details, ?int $ignoreId = null): void
    {
        // Locked in the same order everywhere, so two bookings wait for each other
        $vehicle = Vehicles::lockForUpdate()->find($details['vehicle_id']);
        $driver = Drivers::lockForUpdate()->find($details['driver_id']);

        if (! $vehicle?->is_company_vehicle) {
            $this->refuse('vehicle_id', 'Choose a vehicle marked as a company vehicle.');
        }
        if (! $driver?->is_company_driver) {
            $this->refuse('driver_id', 'Choose a driver marked as a company driver.');
        }

        $busy = fn (string $column, int $id) => VehicleMovement::busyBetween($details['planned_departure_at'], $details['planned_return_at'])
            ->where($column, $id)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->first();

        if ($other = $busy('vehicle_id', $vehicle->id)) {
            $this->refuse('vehicle_id', "{$vehicle->plate_number} is already booked on {$other->chit_number} at that time.");
        }
        if ($other = $busy('driver_id', $driver->id)) {
            $this->refuse('driver_id', "{$driver->full_name} is already booked on {$other->chit_number} at that time.");
        }
    }

    /**
     * Turns the member of staff that logistics named into a driver record, so bookings and
     * the chit work as they do for any driver. Call inside a transaction.
     */
    private function withStaffDriver(array $details): array
    {
        $isStaff = $details['use_staff_driver'] ?? false;
        unset($details['use_staff_driver']);

        if (! $isStaff) {
            return $details;
        }

        ['staff_driver_name' => $name, 'staff_driver_license' => $license, 'staff_driver_phone' => $phone] = $details;
        unset($details['staff_driver_name'], $details['staff_driver_license'], $details['staff_driver_phone']);

        $driver = Drivers::withTrashed()
            ->whereRaw('LOWER(license_number) = ?', [mb_strtolower($license)])
            ->orderByRaw('deleted_at IS NOT NULL')
            ->first() ?? Drivers::withTrashed()->samePerson($name, $phone)->first() ?? new Drivers(['full_name' => $name, 'phone' => $phone]);

        // Logistics is authorising this person to drive for the company
        $driver->fill(['is_company_driver' => true, 'license_number' => $driver->license_number ?: $license]);
        $driver->deleted_at = null;
        $driver->save();

        return ['driver_id' => $driver->id] + $details;
    }

    private function decision(string $status, User $user): array
    {
        return ['status' => $status, 'decided_by' => $user->id, 'decided_at' => now()];
    }

    /** The answers on the request form, with its times in UTC. */
    private function validatedRequest(Request $request, array $extraRules): array
    {
        $validated = $request->validate($extraRules + $this->requestRules($request) + $this->timeRules('required'), [
            'purposes.required' => 'Choose the purpose of the trip.',
            'purpose_other.required' => 'Say what the other purpose is.',
            'passengers.*.name.required' => "Enter each passenger's name.",
            'passengers.max' => 'Enter :max passengers or fewer.',
        ]);
        $this->normaliseTimes($validated);

        return $validated;
    }

    /**
     * The vehicle request form: Section A, request details, and Section B, passengers.
     * It doesn't ask for a vehicle or driver: logistics chooses both.
     */
    private function requestRules(Request $request): array
    {
        return [
            'department' => 'required|string|max:100',
            'contact_phone' => ['required', ...self::PHONE_RULES],
            'purposes' => 'required|array',
            'purposes.*' => ['distinct', Rule::in(array_keys(VehicleMovement::PURPOSES))],
            'purpose_other' => [Rule::excludeIf(! in_array('other', (array) $request->input('purposes'), true)), 'required', 'string', 'max:255'],
            'purpose' => 'required|string|max:255',
            'destination' => 'required|string|max:255',
            'trip_type' => ['required', Rule::in(array_keys(VehicleMovement::TRIP_TYPES))],
            'goods_to_carry' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:1000',

            'passengers' => 'present|array|max:6', // the form has the same limit
            'passengers.*.name' => 'required|string|max:255',
            'passengers.*.department' => 'nullable|string|max:100',
            'passengers.*.designation' => 'nullable|string|max:100',
            'passengers.*.phone' => ['nullable', ...self::PHONE_RULES],
        ];
    }

    private function assignmentRules(Request $request): array
    {
        $isStaff = $request->boolean('use_staff_driver');
        $onlyForStaff = Rule::excludeIf(! $isStaff);

        return [
            'vehicle_id' => 'required|integer',
            // Instead of a driver_id: a member of staff who is not in the driver list
            'use_staff_driver' => 'sometimes|boolean',
            'driver_id' => [Rule::excludeIf($isStaff), 'required', 'integer'],
            'staff_driver_name' => [$onlyForStaff, 'required', 'string', 'max:255'],
            'staff_driver_license' => [$onlyForStaff, 'required', 'string', 'max:50'],
            'staff_driver_phone' => [$onlyForStaff, 'required', ...self::PHONE_RULES],
        ];
    }

    private function timeRules(string $presence, bool $mayBePast = false): array
    {
        $earliest = now()->subMinutes(self::START_GRACE_MINUTES)->toIso8601String();

        return [
            'planned_departure_at' => "{$presence}|date".($mayBePast ? '' : "|after_or_equal:{$earliest}"),
            'planned_return_at' => "{$presence}|date".($presence === 'required' ? '|after:planned_departure_at' : ''),
        ];
    }

    /** The database keeps UTC, whatever offset the browser sent. */
    private function normaliseTimes(array &$validated): void
    {
        foreach (['planned_departure_at', 'planned_return_at'] as $field) {
            if (isset($validated[$field])) {
                $validated[$field] = $this->moment($validated[$field]);
            }
        }
    }

    private function moment(string $value): Carbon
    {
        return Carbon::parse($value)->setTimezone(config('app.timezone'));
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function respond(VehicleMovement $movement, string $message, int $status = 200)
    {
        return response()->json([
            'message' => $message,
            'movement' => new VehicleMovementResource($movement->load(self::RELATIONS)),
        ], $status);
    }

    // Emails go out after the response, so a mail problem never blocks or undoes a trip

    private function emailLogistics(VehicleMovement $movement, string $event, ?User $except = null): void
    {
        defer(fn () => User::where('role', 'logistics')
            ->where('status', 'active')
            ->where($event === 'cancelled' ? 'email_cancelled_trips' : 'email_new_requests', true)
            ->when($except, fn ($query) => $query->whereKeyNot($except->id))
            ->get()
            ->each(fn (User $user) => rescue(fn () => Mail::to($user->email)->send(new VehicleMovementMail($movement, $event, $user->full_name)))));
    }

    private function emailRequester(VehicleMovement $movement, string $event, User $except): void
    {
        defer(function () use ($movement, $event, $except) {
            $account = $movement->requester; // only on chits that logistics issued itself

            if (! $account || ($account->isActive() && $account->isNot($except))) {
                Mail::to($movement->requester_email)->send(new VehicleMovementMail($movement, $event, $movement->requester_name));
            }
        });
    }
}
