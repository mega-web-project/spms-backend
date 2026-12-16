<?php

use App\Mail\VehicleMovementMail;
use App\Models\Alert;
use App\Models\Drivers;
use App\Models\User;
use App\Models\VehicleMovement;
use App\Models\Vehicles;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

const CHITS = '/api/v1/vehicle-movements';
const REQUESTS = '/api/v1/vehicle-requests';

// A 1x1 PNG
const SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

function companyVehicle(string $plate = 'KDA-1', bool $ours = true): Vehicles
{
    return Vehicles::create([
        'plate_number' => $plate, 'vehicle_type' => 'van', 'make' => 'Toyota', 'model' => 'Hiace',
        'color' => 'White', 'company' => 'Ours', 'is_company_vehicle' => $ours,
    ]);
}

function companyDriver(string $name = 'Otieno', bool $ours = true): Drivers
{
    return Drivers::create(['full_name' => $name, 'phone' => '0712345678', 'is_company_driver' => $ours]);
}

/** Trip details leaving and returning the given hours from now. */
function trip(float $leaves = 1, float $returns = 5, array $with = []): array
{
    return $with + [
        'contact_phone' => '+254 712 345 678',
        'purposes' => ['goods'], 'purpose' => 'Collect seed samples',
        'destination' => 'Nakuru depot', 'trip_type' => 'out_of_town', 'passengers' => [],
        'department' => 'Production', 'requester_name' => 'Hana Head', 'requester_email' => 'hana@example.com',
        'planned_departure_at' => now()->addMinutes($leaves * 60)->toISOString(),
        'planned_return_at' => now()->addMinutes($returns * 60)->toISOString(),
    ];
}

beforeEach(function () {
    Mail::fake();
    $this->travelTo('2026-12-16 06:00:00');

    $this->logistics = userWithRole('logistics');
    $this->guard = userWithRole('security');
    $this->van = companyVehicle();
    $this->otieno = companyDriver();

    $this->pair = ['vehicle_id' => $this->van->id, 'driver_id' => $this->otieno->id];

    // Sent without signing in. Only the chit number comes back.
    $this->request = function (array $trip = []): int {
        $chit = asGuest()->postJson(REQUESTS, $trip ?: trip())->assertCreated()->json('chit_number');

        return VehicleMovement::firstWhere('chit_number', $chit)->id;
    };

    $this->approved = function (array $trip = [], array $pair = []): int {
        $id = ($this->request)($trip);
        asUser($this->logistics)->patchJson(CHITS."/{$id}/approve", $pair ?: $this->pair)->assertOk();

        return $id;
    };

    $this->depart = fn (int $id, array $with = []) => asUser($this->guard)
        ->patchJson(CHITS."/{$id}/depart", $with + ['carrying_goods' => false]);
});

test('a chit goes from request to return, recording who did what and when', function () {
    $id = ($this->request)();
    expect(VehicleMovement::find($id))->status->toBe('pending')->department->toBe('Production');

    asUser($this->logistics)->patchJson(CHITS."/{$id}/approve", $this->pair)
        ->assertOk()
        ->assertJsonPath('movement.vehicle.plate_number', 'KDA-1')
        ->assertJsonPath('movement.driver.full_name', 'Otieno')
        ->assertJsonPath('movement.decided_by_name', $this->logistics->full_name);

    $this->travelTo('2026-12-16 07:05:00');
    ($this->depart)($id)
        ->assertOk()
        ->assertJsonPath('movement.status', 'out')
        ->assertJsonPath('movement.departed_at', '2026-12-16T07:05:00.000000Z')
        ->assertJsonPath('movement.departure_verified_by_name', $this->guard->full_name)
        ->assertJsonMissingPath('movement.driver_signature');
    asUser($this->guard)->getJson('/api/v1/security/reports/statistics')->assertJsonPath('CompanyVehiclesOut', 1);

    $this->travelTo('2026-12-16 10:30:00');
    asUser(userWithRole('supervisor'))->patchJson(CHITS."/{$id}/return", ['return_note' => 'Puncture'])
        ->assertOk()
        ->assertJsonPath('movement.status', 'returned')
        ->assertJsonPath('movement.returned_at', '2026-12-16T10:30:00.000000Z')
        ->assertJsonPath('movement.return_note', 'Puncture');
    asUser($this->guard)->getJson('/api/v1/security/reports/statistics')->assertJsonPath('CompanyVehiclesOut', 0);

    $log = collect(asUser($this->guard)->getJson('/api/v1/security/system-logs')->assertOk()->json('records'));
    expect($log->where('module', 'movement')->pluck('action')->all())->toBe(['movement_return', 'movement_out']);
});

test('times are stored in UTC whatever offset is sent', function () {
    $id = ($this->request)(trip(with: [
        'planned_departure_at' => '2026-12-16T12:00:00+03:00', 'planned_return_at' => '2026-12-16T15:00:00+03:00',
    ]));

    expect(VehicleMovement::find($id)->planned_departure_at->toDateTimeString())->toBe('2026-12-16 09:00:00');
});

test('a request needs sensible times and details', function (array $with, string $field) {
    asGuest()->postJson(REQUESTS, $with + trip())->assertJsonValidationErrors($field);
    expect(VehicleMovement::count())->toBe(0);
})->with([
    [['requester_name' => ''], 'requester_name'],
    [['requester_email' => 'hana'], 'requester_email'],
    [['department' => ''], 'department'],
    [['destination' => ''], 'destination'],
    [['purpose' => ''], 'purpose'],
    [['purposes' => []], 'purposes'],
    [['purposes' => ['holiday']], 'purposes.0'],
    [['purposes' => ['goods', 'other']], 'purpose_other'],
    [['contact_phone' => 'call me'], 'contact_phone'],
    [['trip_type' => null], 'trip_type'],
    [['passengers' => null], 'passengers'],
    [['passengers' => array_fill(0, 7, ['name' => 'Ali'])], 'passengers'],
    [['passengers' => [['name' => '', 'phone' => '0712345678']]], 'passengers.0.name'],
    [['planned_departure_at' => '2026-12-15T06:00:00Z'], 'planned_departure_at'],
    [['planned_return_at' => '2026-12-16T06:30:00Z'], 'planned_return_at'],
]);

test('a request can have six passengers', function () {
    $id = ($this->request)(trip(with: ['passengers' => array_fill(0, 6, ['name' => 'Ali'])]));

    expect(VehicleMovement::find($id)->passengers)->toHaveCount(6);
});

test('the whole request form is kept, for logistics and then the gate', function () {
    $answers = [
        'purposes' => ['supplier_visit', 'other'], 'purpose_other' => 'Spare keys', 'trip_type' => 'overnight',
        'goods_to_carry' => 'Two crates, about 40 kg',
        'passengers' => [
            ['name' => 'Hana Head', 'department' => 'Production', 'designation' => 'Manager', 'phone' => '0712000000'],
            ['name' => 'Ali', 'department' => null, 'designation' => null, 'phone' => null],
        ],
    ];
    // The requester has no say in the vehicle or driver
    $id = ($this->approved)(trip(with: $answers + ['vehicle_type_requested' => 'suv', 'driver_type' => 'staff', 'staff_driver_name' => 'Ignored']));

    foreach ([$this->logistics, $this->guard] as $reader) {
        $chit = asUser($reader)->getJson(CHITS."/{$id}")->assertOk()->json('data');
        expect($chit)->toMatchArray($answers + [
            'department' => 'Production', 'requested_by_name' => 'Hana Head', 'requested_by_email' => 'hana@example.com',
            'contact_phone' => '+254 712 345 678', 'vehicle_type_requested' => null, 'driver_type' => null, 'staff_driver_name' => null,
        ]);
    }

    (new VehicleMovementMail(VehicleMovement::find($id), 'requested', 'Lena'))
        ->assertSeeInHtml('Hana Head')
        ->assertSeeInHtml('hana@example.com')
        ->assertSeeInHtml('Supplier visit, Other: Spare keys')
        ->assertSeeInHtml('Two crates, about 40 kg')
        ->assertSeeInHtml('Passengers: 2');
});

test('each step is limited to the right roles', function (string $role, array $allowed) {
    $user = userWithRole($role);
    $id = ($this->request)();

    $calls = [
        'list' => ['getJson', CHITS],
        'options' => ['getJson', CHITS.'/options?'.http_build_query(trip())],
        'issue' => ['postJson', CHITS],
        'approve' => ['patchJson', CHITS."/{$id}/approve"],
        'decline' => ['patchJson', CHITS."/{$id}/decline"],
        'depart' => ['patchJson', CHITS."/{$id}/depart"],
        'return' => ['patchJson', CHITS."/{$id}/return"],
        'cancel' => ['patchJson', CHITS."/{$id}/cancel"],
    ];

    $open = collect($calls)->filter(fn ($call) => asUser($user)->{$call[0]}($call[1])->status() !== 403)->keys()->all();

    expect($open)->toBe($allowed);
})->with([
    ['logistics', ['list', 'options', 'issue', 'approve', 'decline', 'depart', 'return', 'cancel']],
    ['security', ['list', 'depart', 'return']],
    ['supervisor', ['list', 'depart', 'return']],
    ['warehouse', []],
    ['safety_officer', []],
]);

test('anyone can send a request, but signed-out people cannot list, open or change any', function () {
    asGuest()->postJson(REQUESTS, trip())
        ->assertCreated()
        ->assertExactJson(['message' => 'Request sent to logistics.', 'chit_number' => VehicleMovement::sole()->chit_number]);

    asGuest()->getJson(REQUESTS)->assertMethodNotAllowed();
    asGuest()->getJson(CHITS)->assertUnauthorized();
    asGuest()->getJson(CHITS.'/1')->assertUnauthorized();
    asGuest()->postJson(CHITS, trip() + $this->pair)->assertUnauthorized();
    foreach (['approve', 'decline', 'cancel', 'depart', 'return'] as $step) {
        asGuest()->patchJson(CHITS."/1/{$step}")->assertUnauthorized();
    }
});

test('anyone can follow a request with its chit number, from sent to returned', function () {
    $id = ($this->request)();
    $chit = VehicleMovement::find($id)->chit_number;
    $track = fn () => asGuest()->getJson(REQUESTS."/track?chit_number={$chit}")->assertOk();

    $track()->assertJson(['chit_number' => $chit, 'status' => 'pending', 'destination' => 'Nakuru depot', 'plate_number' => null, 'decided_at' => null]);

    asUser($this->logistics)->patchJson(CHITS."/{$id}/approve", $this->pair)->assertOk();
    $track()->assertJson(['status' => 'approved', 'plate_number' => 'KDA-1', 'decided_at' => '2026-12-16T06:00:00.000000Z', 'departed_at' => null]);

    ($this->depart)($id)->assertOk();
    $track()->assertJson(['status' => 'out', 'departed_at' => '2026-12-16T06:00:00.000000Z', 'returned_at' => null]);

    asUser($this->guard)->patchJson(CHITS."/{$id}/return")->assertOk();
    $track()->assertJson(['status' => 'returned', 'returned_at' => '2026-12-16T06:00:00.000000Z']);
});

test('following a request shows nothing personal', function () {
    $id = ($this->request)(trip(with: ['passengers' => [['name' => 'Ali', 'phone' => '0712000000']], 'goods_to_carry' => 'Cash box', 'notes' => 'Private']));
    asUser($this->logistics)->patchJson(CHITS."/{$id}/decline", ['decision_note' => 'No fuel'])->assertOk();

    $shown = asGuest()->getJson(REQUESTS.'/track?chit_number='.VehicleMovement::find($id)->chit_number)->assertOk()->assertJsonPath('status', 'declined')->json();

    expect(array_keys($shown))->toEqualCanonicalizing([
        'chit_number', 'status', 'destination', 'planned_departure_at', 'planned_return_at',
        'created_at', 'decided_at', 'departed_at', 'returned_at', 'plate_number',
    ]);
});

test('a chit number can be typed in any usual way, and a wrong one is explained', function (string $typed, int $status) {
    VehicleMovement::find(($this->request)())->forceFill(['chit_number' => 'VM-VMPX-4RMD'])->save();

    asGuest()->getJson(REQUESTS.'/track?'.http_build_query(['chit_number' => $typed]))
        ->assertStatus($status)
        ->assertJsonPath($status === 200 ? 'chit_number' : 'message', fn ($value) => $status !== 404 || str_contains($value, 'No request has this chit number'));
})->with([
    ['VM-VMPX-4RMD', 200], ['vm-vmpx-4rmd', 200], [' VM VMPX 4RMD ', 200], ['VMVMPX4RMD', 200], ['vmpx4rmd', 200],
    ['VM-VMPX-4RMC', 404], ['VM-VMPX', 404], ['VM-VMPX-4RM%', 404], ['Nakuru', 404], ['99999999999999999999', 404], ['', 422],
]);

test('chit numbers are random and cannot be chosen', function () {
    $chits = collect(range(1, 50))->map(fn () => VehicleMovement::create(
        ['planned_departure_at' => now(), 'planned_return_at' => now()->addHour(), 'chit_number' => 'VM-MINE'] + trip()
    )->chit_number);

    expect($chits->unique())->toHaveCount(50)
        ->and($chits->every(fn ($chit) => preg_match('/^VM-[BCDFGHJKMNPQRSTVWXYZ2-9]{4}-[BCDFGHJKMNPQRSTVWXYZ2-9]{4}$/', $chit) === 1))->toBeTrue()
        ->and($chits->all())->not->toBe($chits->sort()->values()->all());
});

test('a chit keeps its number from request to return', function () {
    $id = ($this->approved)();
    $chit = VehicleMovement::find($id)->chit_number;
    ($this->depart)($id, ['chit_number' => 'VM-MINE'])->assertOk()->assertJsonPath('movement.chit_number', $chit);
    asUser($this->guard)->patchJson(CHITS."/{$id}/return")->assertOk()->assertJsonPath('movement.chit_number', $chit);
});

test('older chits, whose numbers can be guessed, are only for signed-in people', function () {
    $id = ($this->approved)();
    VehicleMovement::find($id)->forceFill(['chit_number' => 'VM-00001'])->save();

    foreach (['VM-00001', '1', 'VM-00002'] as $typed) { // the last one doesn't exist, which must not show
        asGuest()->getJson(REQUESTS.'/track?chit_number='.$typed)
            ->assertNotFound()->assertJsonPath('message', fn ($message) => str_contains($message, "can't be tracked here"));
    }
    foreach (['VM-00001', '1'] as $typed) {
        asUser($this->guard)->getJson(CHITS.'?search='.$typed)->assertJsonCount(1, 'data');
    }
});

test('going through chit numbers is slowed down', function () {
    foreach (range(1, 20) as $number) {
        asGuest()->getJson(REQUESTS."/track?chit_number={$number}")->assertNotFound();
    }

    asGuest()->getJson(REQUESTS.'/track?chit_number=21')->assertTooManyRequests();
    ($this->request)(); // sending one still works
});

test('the gate only sees trips that logistics has authorised', function () {
    $waiting = ($this->request)();
    $declined = ($this->request)();
    asUser($this->logistics)->patchJson(CHITS."/{$declined}/decline", ['decision_note' => 'No fuel'])->assertOk();
    $approved = ($this->approved)();

    asUser($this->guard)->getJson(CHITS)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $approved)
        ->assertJsonPath('counts.pending', 0);
    asUser($this->guard)->getJson(CHITS.'?status[]=pending')->assertJsonCount(0, 'data');
    asUser($this->guard)->getJson(CHITS."/{$waiting}")->assertNotFound();
    asUser($this->guard)->getJson(CHITS."/{$declined}")->assertNotFound();

    foreach ([$this->logistics, userWithRole('admin')] as $manager) {
        asUser($manager)->getJson(CHITS)->assertJsonCount(3, 'data');
        asUser($manager)->getJson(CHITS."/{$waiting}")->assertOk();
    }
});

test('a flood of requests from one place is stopped', function () {
    foreach (range(1, 10) as $_) {
        ($this->request)();
    }

    asGuest()->postJson(REQUESTS, trip())->assertTooManyRequests()->assertJsonPath('message', fn ($message) => str_contains($message, 'call logistics'));
    expect(VehicleMovement::count())->toBe(10);

    $this->travel(61)->seconds();
    ($this->request)();
});

test('a signature from before drivers stopped signing is shown on an opened chit only', function () {
    $id = ($this->approved)();
    // Nothing can add one now
    ($this->depart)($id, ['driver_signature' => SIGNATURE])->assertOk();
    expect(VehicleMovement::find($id)->driver_signature)->toBeNull();

    VehicleMovement::find($id)->forceFill(['driver_signature' => SIGNATURE])->save();
    asUser($this->guard)->getJson(CHITS."/{$id}")->assertJsonPath('data.driver_signature', SIGNATURE);
    asUser($this->logistics)->getJson(CHITS."/{$id}")->assertJsonPath('data.driver_signature', SIGNATURE);
    asUser($this->guard)->getJson(CHITS)->assertJsonMissingPath('data.0.driver_signature');
});

// ------------------------------------------------------------------ logistics

test('logistics can issue a chit without a request', function () {
    asUser($this->logistics)->postJson(CHITS, trip())->assertJsonValidationErrors(['vehicle_id', 'driver_id']);
    asUser($this->logistics)->postJson(CHITS, trip() + $this->pair)
        ->assertCreated()
        ->assertJsonPath('movement.status', 'approved')
        ->assertJsonPath('movement.requested_by_name', $this->logistics->full_name)
        ->assertJsonPath('movement.decided_by_name', $this->logistics->full_name);
});

test('logistics can log a trip out and back in, under its own name', function () {
    $id = ($this->approved)();

    asUser($this->logistics)->patchJson(CHITS."/{$id}/depart", ['carrying_goods' => false])
        ->assertOk()
        ->assertJsonPath('movement.status', 'out')
        ->assertJsonPath('movement.departure_verified_by_name', $this->logistics->full_name);
    asUser($this->logistics)->patchJson(CHITS."/{$id}/return")
        ->assertOk()
        ->assertJsonPath('movement.status', 'returned')
        ->assertJsonPath('movement.return_verified_by_name', $this->logistics->full_name);
});

test('logistics can authorise a request with a member of staff as the driver', function () {
    $useStaff = [
        'vehicle_id' => $this->van->id, 'use_staff_driver' => true,
        'staff_driver_name' => 'Jane Staff', 'staff_driver_license' => 'DL-77', 'staff_driver_phone' => '0799000111',
    ];

    $id = ($this->request)();
    asUser($this->logistics)->patchJson(CHITS."/{$id}/approve", ['vehicle_id' => $this->van->id, 'use_staff_driver' => true])
        ->assertJsonValidationErrors(['staff_driver_name', 'staff_driver_license', 'staff_driver_phone']);
    expect(Drivers::where('full_name', 'Jane Staff')->exists())->toBeFalse();

    asUser($this->logistics)->patchJson(CHITS."/{$id}/approve", $useStaff)
        ->assertOk()
        ->assertJsonPath('movement.driver.full_name', 'Jane Staff');
    ($this->depart)($id)->assertOk();
    expect(Drivers::firstWhere('license_number', 'DL-77'))->is_company_driver->toBeTrue()->phone->toBe('0799000111');

    // The same person again is the same record, so they can't be on two trips at once
    $other = ($this->request)();
    asUser($this->logistics)->patchJson(CHITS."/{$other}/approve", ['vehicle_id' => companyVehicle('KDB-2')->id, 'staff_driver_license' => 'dl-77'] + $useStaff)
        ->assertJsonValidationErrors('driver_id');
    expect(Drivers::where('full_name', 'Jane Staff')->count())->toBe(1);
});

test('logistics can issue a chit with a staff driver', function () {
    asUser($this->logistics)->postJson(CHITS, trip(with: [
        'staff_driver_name' => 'Jane Staff', 'staff_driver_license' => 'DL-77', 'staff_driver_phone' => '0799000111',
        'vehicle_id' => $this->van->id, 'use_staff_driver' => true,
    ]))
        ->assertCreated()
        ->assertJsonPath('movement.driver.full_name', 'Jane Staff')
        ->assertJsonPath('movement.department', 'Production');
});

test('a request cannot authorise itself or claim to come from an account', function () {
    $id = ($this->request)(trip() + $this->pair + ['status' => 'approved', 'requested_by' => $this->logistics->id]);

    expect(VehicleMovement::find($id))->status->toBe('pending')->vehicle_id->toBeNull()->requested_by->toBeNull();
});

test('only company vehicles and drivers can be sent', function () {
    $id = ($this->request)();
    $supplier = ['vehicle_id' => companyVehicle('SUP-1', false)->id, 'driver_id' => companyDriver('Supplier', false)->id];

    foreach (['vehicle_id', 'driver_id'] as $field) {
        asUser($this->logistics)->patchJson(CHITS."/{$id}/approve", [$field => $supplier[$field]] + $this->pair)
            ->assertJsonValidationErrors($field);
    }

    $options = asUser($this->logistics)->getJson(CHITS.'/options?'.http_build_query(trip()))->assertOk();
    expect($options->json('vehicles.*.plate_number'))->toBe(['KDA-1'])
        ->and($options->json('drivers.*.full_name'))->toBe(['Otieno']);
});

test('a vehicle or driver cannot be on two trips at once', function (float $leaves, float $returns, bool $free) {
    $first = ($this->approved)(trip(2, 6));
    $second = ($this->request)(trip($leaves, $returns));
    $otherVan = companyVehicle('KDB-2');
    $otherDriver = companyDriver('Wanjiru');

    $options = asUser($this->logistics)->getJson(CHITS.'/options?'.http_build_query(trip($leaves, $returns)))->json();
    expect(collect($options['vehicles'])->firstWhere('id', $this->van->id)['busy_on'])->toBe($free ? null : VehicleMovement::find($first)->chit_number);

    $approve = fn (array $with) => asUser($this->logistics)->patchJson(CHITS."/{$second}/approve", $with + $this->pair);

    if (! $free) {
        $approve(['driver_id' => $otherDriver->id])->assertJsonValidationErrors('vehicle_id');
        $approve(['vehicle_id' => $otherVan->id])->assertJsonValidationErrors('driver_id');
        $approve(['vehicle_id' => $otherVan->id, 'driver_id' => $otherDriver->id])->assertOk();
    } else {
        $approve([])->assertOk();
    }
})->with([
    'inside' => [3, 4, false],
    'overlaps the start' => [1, 3, false],
    'overlaps the end' => [5, 8, false],
    'straight after' => [6, 8, true],
    'straight before' => [1, 2, true],
]);

test('declined and cancelled trips free the vehicle', function () {
    $id = ($this->approved)();
    asUser($this->logistics)->patchJson(CHITS."/{$id}/cancel")->assertOk();

    expect(VehicleMovement::find(($this->approved)())->vehicle_id)->toBe($this->van->id);
});

test('an authorised trip can be reassigned and rescheduled until it leaves', function () {
    $id = ($this->approved)();
    $newVan = companyVehicle('KDB-2');

    // Same driver and times: the trip must not clash with itself
    asUser($this->logistics)->patchJson(CHITS."/{$id}/approve", ['vehicle_id' => $newVan->id] + $this->pair)
        ->assertOk()->assertJsonPath('movement.vehicle.plate_number', 'KDB-2');
    asUser($this->logistics)->patchJson(CHITS."/{$id}/approve", $this->pair + ['planned_return_at' => now()->addMinutes(30)->toISOString()])
        ->assertJsonValidationErrors('planned_return_at');

    ($this->depart)($id)->assertOk();
    asUser($this->logistics)->patchJson(CHITS."/{$id}/approve", $this->pair)->assertJsonValidationErrors('status');
    asUser($this->logistics)->patchJson(CHITS."/{$id}/cancel")->assertJsonValidationErrors('status');
});

test('declining needs a reason', function () {
    $id = ($this->request)();

    asUser($this->logistics)->patchJson(CHITS."/{$id}/decline")->assertJsonValidationErrors('decision_note');
    asUser($this->logistics)->patchJson(CHITS."/{$id}/decline", ['decision_note' => 'No fuel'])
        ->assertOk()->assertJsonPath('movement.status', 'declined');
    asUser($this->logistics)->patchJson(CHITS."/{$id}/approve", $this->pair)->assertJsonValidationErrors('status');
});

test('only logistics and admins choose which vehicles and drivers are the companys', function () {
    foreach (['vehicles' => ['is_company_vehicle', $this->van], 'drivers' => ['is_company_driver', $this->otieno]] as $path => [$field, $record]) {
        asUser($this->guard)->putJson("/api/v1/security/{$path}/{$record->id}", [$field => false])->assertOk();
        expect($record->fresh()->$field)->toBeTrue();

        asUser($this->logistics)->putJson("/api/v1/security/{$path}/{$record->id}", [$field => false])
            ->assertOk()->assertJsonPath($field, false);
    }
});

// ---------------------------------------------------------------------- gate

test('a vehicle cannot leave without an authorised chit', function () {
    $pending = ($this->request)();
    ($this->depart)($pending)->assertJsonValidationErrors('status');

    expect(VehicleMovement::find($pending)->status)->toBe('pending');
});

test('a chit expires at its return time, until logistics sets new times', function () {
    $id = ($this->approved)();
    $this->travel(6)->hours();

    ($this->depart)($id)->assertJsonValidationErrors('status');
    asUser($this->logistics)->patchJson(CHITS."/{$id}/approve", $this->pair)->assertJsonValidationErrors('planned_return_at');
    asUser($this->logistics)->patchJson(CHITS."/{$id}/approve", $this->pair + array_intersect_key(trip(), ['planned_departure_at' => 1, 'planned_return_at' => 1]))->assertOk();
    ($this->depart)($id)->assertOk();
});

test('goods need a way bill number, and trips without goods keep none', function () {
    $id = ($this->approved)();
    $bill = ['way_bill_number' => 'WB-9', 'item' => 'Maize seed', 'quantity' => 2.5, 'units' => 'bags', 'remarks' => null];

    ($this->depart)($id, ['carrying_goods' => true])->assertJsonValidationErrors('waybill_details.way_bill_number');
    ($this->depart)($id, ['carrying_goods' => true, 'waybill_details' => $bill])
        ->assertOk()
        ->assertJsonPath('movement.waybill_details', array_filter($bill));

    $next = ($this->approved)(trip(), ['vehicle_id' => companyVehicle('KDB-2')->id, 'driver_id' => companyDriver('Wanjiru')->id]);
    ($this->depart)($next, ['waybill_details' => $bill])->assertOk()->assertJsonPath('movement.waybill_details', null);
});

test('a vehicle or driver still out cannot leave again', function () {
    $first = ($this->approved)(trip(1, 2));
    $second = ($this->approved)(trip(3, 5), ['vehicle_id' => companyVehicle('KDB-2')->id] + $this->pair);
    $third = ($this->approved)(trip(6, 8));
    ($this->depart)($first)->assertOk();

    ($this->depart)($second)->assertJsonValidationErrors('driver_id');
    ($this->depart)($third)->assertJsonValidationErrors('vehicle_id');

    asUser($this->guard)->patchJson(CHITS."/{$first}/return")->assertOk();
    ($this->depart)($third)->assertOk();
    asUser($this->guard)->patchJson(CHITS."/{$first}/return")->assertJsonValidationErrors('status');
});

test('a vehicle with an open check-in must be checked out first', function () {
    $id = ($this->approved)();
    $visit = Visit::create(['visit_type' => 'vehicles', 'vehicle_id' => $this->van->id, 'purpose' => 'delivery', 'status' => 'checked_in', 'checked_in_at' => now()]);

    ($this->depart)($id)->assertJsonValidationErrors('vehicle_id');
    $visit->update(['status' => 'checked_out', 'checked_out_at' => now()]);
    ($this->depart)($id)->assertOk();
});

test('a company vehicle that is out cannot be checked in as a visitor', function () {
    $id = ($this->approved)();
    ($this->depart)($id)->assertOk();
    $checkIn = fn () => asUser($this->guard)->postJson('/api/v1/security/vehicles/check-in', [
        'plate_number' => 'KDA-1', 'vehicle_type' => 'van', 'purpose' => 'delivery', 'driver_name' => 'New', 'driver_phone' => '0799999999',
    ]);

    $checkIn()->assertUnprocessable();
    expect(Visit::count())->toBe(0)->and(Drivers::where('full_name', 'New')->exists())->toBeFalse();

    asUser($this->guard)->patchJson(CHITS."/{$id}/return")->assertOk();
    $checkIn()->assertCreated();
});

test('a late vehicle raises one alert, which clears when it returns', function () {
    $id = ($this->approved)(trip(1, 2));
    ($this->depart)($id)->assertOk();
    $late = fn () => Alert::where('type', 'late_return')->where('resolved', false)->count();

    $this->travelTo('2026-12-16 08:29:00');
    $this->artisan('alerts:scan-overstay')->assertSuccessful();
    expect($late())->toBe(0);

    $this->travelTo('2026-12-16 08:30:00');
    $this->artisan('alerts:scan-overstay')->assertSuccessful();
    $this->artisan('alerts:scan-overstay')->assertSuccessful();
    expect($late())->toBe(1);

    asUser($this->guard)->patchJson(CHITS."/{$id}/return")->assertOk();
    expect($late())->toBe(0);
});

test('company vehicles on site do not raise overstay alerts, others still do', function () {
    foreach ([$this->van, companyVehicle('SUP-1', false)] as $vehicle) {
        Visit::create(['visit_type' => 'vehicles', 'vehicle_id' => $vehicle->id, 'purpose' => 'x', 'status' => 'checked_in', 'checked_in_at' => now()->subHours(5)]);
    }
    Visit::create(['visit_type' => 'visitors', 'purpose' => 'x', 'status' => 'checked_in', 'checked_in_at' => now()->subHours(5)]);

    $this->artisan('alerts:scan-overstay')->assertSuccessful();

    expect(Alert::where('type', 'overstay')->count())->toBe(2)
        ->and(Alert::where('message', 'like', '%KDA-1%')->exists())->toBeFalse();
});

// ---------------------------------------------------------------------- list

test('chits can be found by name, plate, driver, destination or number', function (string $search, bool $found) {
    VehicleMovement::find(($this->approved)())->forceFill(['chit_number' => 'VM-K7PX-4RMD'])->save();

    asUser($this->guard)->getJson(CHITS.'?'.http_build_query(['search' => $search, 'status' => ['approved']]))
        ->assertOk()->assertJsonCount($found ? 1 : 0, 'data');
})->with([['hana h', true], ['kda', true], ['OTIENO', true], ['nakuru', true], ['VM-K7PX-4RMD', true], ['k7px 4rmd', true], ['VM-K7PX-4RMC', false], ['zzz', false]]);

test('a chit that logistics issued itself can be found by the name of who issued it', function () {
    $issuer = userWithRole('logistics', ['full_name' => 'Lena Issuer']);
    asUser($issuer)->postJson(CHITS, trip(with: $this->pair))->assertCreated();

    asUser($this->guard)->getJson(CHITS.'?search=lena')->assertOk()->assertJsonCount(1, 'data');
    asUser($this->guard)->getJson(CHITS.'?search=lena&status[]=returned')->assertJsonCount(0, 'data'); // the other filters still count
});

// --------------------------------------------------------------------- email

test('each step emails the right people', function () {
    userWithRole('logistics', ['status' => 'inactive']);
    $sent = fn (string $event, string $to) => Mail::assertSent(
        VehicleMovementMail::class, fn ($mail) => $mail->event === $event && $mail->hasTo($to)
    );

    $id = ($this->request)();
    $sent('requested', $this->logistics->email);
    Mail::assertSentCount(1); // nothing to the address typed in until logistics decides

    asUser($this->logistics)->patchJson(CHITS."/{$id}/approve", $this->pair)->assertOk();
    $sent('approved', 'hana@example.com');
    asUser($this->logistics)->patchJson(CHITS."/{$id}/cancel")->assertOk();
    $sent('cancelled', 'hana@example.com');

    $second = ($this->request)();
    asUser($this->logistics)->patchJson(CHITS."/{$second}/decline", ['decision_note' => 'No fuel'])->assertOk();
    $sent('declined', 'hana@example.com');

    Mail::assertSentCount(5); // the second request is the fifth
});

test('a chit issued by one logistics person and cancelled by another tells the issuer', function () {
    $id = asUser($this->logistics)->postJson(CHITS, trip() + $this->pair)->assertCreated()->json('movement.id');
    Mail::assertNothingSent();

    asUser(userWithRole('admin'))->patchJson(CHITS."/{$id}/cancel")->assertOk();
    Mail::assertSent(VehicleMovementMail::class, fn ($mail) => $mail->event === 'cancelled' && $mail->hasTo($this->logistics->email));
});

test('emails show local time, the vehicle and the reason, and escape what people typed', function () {
    $id = ($this->approved)(trip(with: ['destination' => '<b>Nakuru</b>']));
    config(['app.frontend_url' => 'https://app.example.com/', 'app.display_timezone' => 'Africa/Lagos']);

    (new VehicleMovementMail(VehicleMovement::find($id), 'approved', 'Ann'))
        ->assertSeeInHtml('Wed 16 Dec 2026, 08:00') // 07:00 UTC in Lagos
        ->assertSeeInHtml('KDA-1')
        ->assertSeeInHtml('&lt;b&gt;Nakuru&lt;/b&gt;', false)
        ->assertSeeInHtml('contact logistics')
        ->assertDontSeeInHtml('https://app.example.com'); // they have no account to open it with
    (new VehicleMovementMail(VehicleMovement::find($id), 'requested', 'Lena'))
        ->assertSeeInHtml("https://app.example.com/vehicle-movement?chit={$id}");
});
