<?php

use App\Models\Alert;
use App\Models\Drivers;
use App\Models\GoodsItem;
use App\Models\Inspection;
use App\Models\InspectionLocation;
use App\Models\Vehicles;
use App\Models\Visit;
use App\Models\Visitors;
use Aws\Result;
use GuzzleHttp\Promise\Create;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->guard = userWithRole('security');
});

/** Check-in details for a vehicle. Every vehicle gets its own plate unless one is given. */
function arrival(array $with = []): array
{
    static $plate = 0;

    return $with + [
        'plate_number' => 'KAA-'.++$plate, 'vehicle_type' => 'truck', 'make' => 'Isuzu', 'model' => 'FRR',
        'color' => 'White', 'vehicle_company' => 'Acme', 'purpose' => 'delivery',
        'driver_name' => 'Kofi Mensah', 'driver_phone' => '0711111111',
    ];
}

function checkInVehicle(array $with = []): Visit
{
    $id = asUser(test()->guard)->postJson('/api/v1/security/vehicles/check-in', arrival($with))
        ->assertCreated()->json('visit.id');

    return Visit::findOrFail($id);
}

function leave(Visit $visit): void
{
    asUser(test()->guard)->postJson("/api/v1/security/vehicles/check-out/{$visit->id}", [
        'goods_verified' => true, 'weight_checked' => true, 'photo_documented' => true,
    ])->assertOk();
}

// ------------------------------------------------------------- way bill lines

test('way bill quantities are kept exactly', function (int|float $quantity) {
    $visit = checkInVehicle(['brought_with_waybill' => true, 'waybill_entries' => [
        ['item' => 'Maize', 'quantity' => $quantity, 'units' => 'tons', 'way_bill_number' => 'WB-1', 'from' => 'Nakuru'],
    ]]);

    asUser($this->guard)->postJson('/api/v1/security/goods', [
        'visit_id' => $visit->id, 'waybill_entries' => [['description' => 'Beans', 'quantity' => $quantity]],
    ])->assertCreated();

    $lines = asUser($this->guard)->getJson("/api/v1/security/goods/{$visit->id}")->json('goods_items');

    expect($visit->fresh()->brought_with_waybill)->toBeTrue()
        ->and(array_column($lines, 'description'))->toBe(['Maize', 'Beans'])
        ->and($lines[0]['quantity'])->toEqual($quantity)
        ->and($lines[1]['quantity'])->toEqual($quantity)
        ->and($lines[0])->toMatchArray(['unit' => 'tons', 'way_bill_number' => 'WB-1', 'origin_location' => 'Nakuru', 'waybill_flow' => 'in']);
})->with([2.5, 0.75, 120]);

test('an incomplete way bill line is refused with a reason, and nothing is saved', function (array $line, string $reason) {
    $good = ['item' => 'Maize', 'quantity' => 5];

    asUser($this->guard)->postJson('/api/v1/security/vehicles/check-in', arrival(['waybill_entries' => [$good, $line]]))
        ->assertUnprocessable()->assertJsonPath('message', $reason);
    expect(Visit::count())->toBe(0);

    $visit = checkInVehicle();
    asUser($this->guard)->postJson('/api/v1/security/goods', ['visit_id' => $visit->id, 'waybill_entries' => [$good, $line]])
        ->assertUnprocessable()->assertJsonPath('message', $reason);
    expect(GoodsItem::count())->toBe(0);
})->with([
    'no quantity' => [['item' => 'Beans'], 'Way bill 2 needs a quantity.'],
    'zero' => [['item' => 'Beans', 'quantity' => 0], 'The quantity on way bill 2 must be more than 0.'],
    'no item' => [['quantity' => 3], 'Way bill 2 needs an item or a description.'],
]);

// ----------------------------------------------------------- completed visits

test('a guard cannot change the goods of a completed visit, a supervisor can', function () {
    $visit = checkInVehicle(['items' => [['description' => 'Seed', 'quantity' => 10]]]);
    $item = $visit->goods_items()->value('id');
    leave($visit);

    $attempts = fn ($user) => [
        asUser($user)->postJson('/api/v1/security/goods', ['visit_id' => $visit->id, 'items' => [['description' => 'Extra', 'quantity' => 1]]])->status(),
        asUser($user)->postJson('/api/v1/security/goods/verify', ['id' => $visit->id, 'goods_verified' => false])->status(),
        asUser($user)->deleteJson("/api/v1/security/goods/items/{$item}")->status(),
    ];

    expect($attempts($this->guard))->toBe([403, 403, 403])
        ->and($visit->goods_items()->pluck('description')->all())->toBe(['Seed'])
        ->and($attempts(userWithRole('supervisor')))->toBe([201, 200, 200]);
});

test('a guard can still correct goods while the vehicle is on site', function () {
    $visit = checkInVehicle(['items' => [['description' => 'Seed', 'quantity' => 10]]]);

    asUser($this->guard)->deleteJson('/api/v1/security/goods/items/'.$visit->goods_items()->value('id'))->assertOk();
});

// -------------------------------------------------------- drivers and vehicles

test('drivers who share a phone are recorded as different people', function () {
    $kofi = checkInVehicle();
    $ama = checkInVehicle(['driver_name' => 'Ama Owusu']);
    leave($kofi);
    $again = checkInVehicle(['driver_name' => 'kofi mensah']);

    expect($ama->driver->full_name)->toBe('Ama Owusu')
        ->and($ama->driver_id)->not->toBe($kofi->driver_id)
        ->and($again->driver_id)->toBe($kofi->driver_id);
});

test('drivers can be registered with a shared phone, but not twice', function () {
    $add = fn (array $driver) => asUser($this->guard)->postJson('/api/v1/security/drivers', $driver + ['phone' => '0722']);

    $add(['full_name' => 'Kofi'])->assertCreated();
    $ama = $add(['full_name' => 'Ama'])->assertCreated()->json('id');
    $add(['full_name' => 'KOFI'])->assertUnprocessable();

    asUser($this->guard)->putJson("/api/v1/security/drivers/{$ama}", ['full_name' => 'Kofi'])->assertUnprocessable();
    asUser($this->guard)->putJson("/api/v1/security/drivers/{$ama}", ['full_name' => 'Ama', 'license_number' => 'DL-1'])->assertOk();
});

test('a deleted vehicle and driver can come back through the gate', function () {
    $first = checkInVehicle(['plate_number' => 'KBZ-9']);
    leave($first);

    asUser($this->guard)->deleteJson("/api/v1/security/vehicles/{$first->vehicle_id}")->assertOk();
    asUser($this->guard)->deleteJson("/api/v1/security/drivers/{$first->driver_id}")->assertOk();

    // The history still names them
    asUser($this->guard)->getJson('/api/v1/security/check-out/history')
        ->assertJsonPath('records.0.plate_number', 'KBZ-9')
        ->assertJsonPath('records.0.name', 'Kofi Mensah');

    $second = checkInVehicle(['plate_number' => 'KBZ-9']);

    expect($second->vehicle_id)->toBe($first->vehicle_id)
        ->and($second->driver_id)->toBe($first->driver_id)
        ->and(Vehicles::where('plate_number', 'KBZ-9')->count())->toBe(1)
        ->and(Drivers::count())->toBe(1);
});

test('a deleted vehicle can be registered again with new details', function () {
    $data = ['plate_number' => 'KBZ-9', 'vehicle_type' => 'truck', 'make' => 'Isuzu', 'model' => 'FRR', 'color' => 'White', 'company' => 'Acme'];
    $add = fn (array $with = []) => asUser($this->guard)->postJson('/api/v1/security/vehicles', $with + $data);

    $id = $add()->assertCreated()->json('id');
    $add()->assertUnprocessable();

    asUser($this->guard)->deleteJson("/api/v1/security/vehicles/{$id}")->assertOk();
    $add(['color' => 'Blue'])->assertCreated()->assertJsonPath('id', $id)->assertJsonPath('color', 'Blue');
    asUser($this->guard)->getJson('/api/v1/security/vehicles')->assertJsonCount(1);
});

// -------------------------------------------------------------------- photos

/**
 * The real S3 code with the network replaced, so the tests see exactly what AWS would.
 * (Storage::fake cannot tell private from public on Windows.)
 */
function recordS3(): ArrayObject
{
    $sent = new ArrayObject;

    config(['filesystems.disks.s3' => [
        'driver' => 's3', 'key' => 'test', 'secret' => 'test', 'region' => 'eu-west-1', 'bucket' => 'photos',
        'handler' => function ($command) use ($sent) {
            $sent[] = [$command->getName(), $command['Key'] ?? null, $command['ACL'] ?? null];

            return Create::promiseFor(new Result);
        },
    ]]);
    Storage::forgetDisk('s3');

    return $sent;
}

function uploadPhoto(string $url, array $data)
{
    return asUser(test()->guard)
        ->post($url, $data + ['image' => UploadedFile::fake()->image('me.jpg')], ['Accept' => 'application/json']);
}

test('photos are stored privately and shown through signed links that expire', function (string $url, array $data, string $model) {
    $sent = recordS3();
    InspectionLocation::create(['name' => 'Gate']);

    uploadPhoto($url, $data)->assertCreated();
    $record = $model::sole();

    expect($sent->getArrayCopy())->toBe([['PutObject', $record->image, 'private']])
        ->and($record->image_url)->toContain($record->image, 'X-Amz-Signature=', 'X-Amz-Expires=43200');
})->with([
    'visitor' => ['/api/v1/security/visitors/check-in', ['full_name' => 'Alice', 'phone_number' => '07', 'purpose' => 'Meeting', 'person_to_visit' => 'Boss'], Visitors::class],
    'driver' => ['/api/v1/security/drivers', ['full_name' => 'Kofi', 'phone' => '07'], Drivers::class],
    'vehicle' => ['/api/v1/security/vehicles', ['plate_number' => 'K1', 'vehicle_type' => 'truck', 'make' => 'Isuzu', 'model' => 'FRR', 'color' => 'White', 'company' => 'Acme'], Vehicles::class],
    'inspection' => ['/api/v1/security/inspection/scan/1', ['condition' => 'good'], Inspection::class],
]);

test('replacing a photo stores the new one privately, then removes the old one', function (string $type, array $data, string $model) {
    $sent = recordS3();

    $id = uploadPhoto("/api/v1/security/{$type}", $data)->assertCreated()->json('id');
    $old = $model::sole()->image;
    uploadPhoto("/api/v1/security/{$type}/{$id}", ['_method' => 'PUT'])->assertOk();

    expect(array_slice($sent->getArrayCopy(), 1))->toBe([
        ['PutObject', $model::sole()->image, 'private'],
        ['DeleteObject', $old, null],
    ]);
})->with([
    ['drivers', ['full_name' => 'Kofi', 'phone' => '07'], Drivers::class],
    ['vehicles', ['plate_number' => 'K1', 'vehicle_type' => 'truck', 'make' => 'Isuzu', 'model' => 'FRR', 'color' => 'White', 'company' => 'Acme'], Vehicles::class],
]);

test('photos uploaded before this change can be made private', function () {
    $sent = recordS3();
    Visitors::create(['full_name' => 'Alice', 'phone_number' => '07', 'image' => 'old/a.jpg']);
    Drivers::create(['full_name' => 'Kofi', 'phone' => '07', 'image' => 'old/b.jpg'])->delete();
    Drivers::create(['full_name' => 'No photo', 'phone' => '08']);

    $this->artisan('photos:make-private')->expectsOutputToContain('made private: 2. Failed: 0')->assertSuccessful();

    expect($sent->getArrayCopy())->toEqualCanonicalizing([
        ['PutObjectAcl', 'old/a.jpg', 'private'],
        ['PutObjectAcl', 'old/b.jpg', 'private'],
    ]);
});

// ------------------------------------------------------------------- reports

test('report totals cover the chosen period, and on-site totals are current', function () {
    $visit = fn (string $type, string $in, ?string $out) => Visit::create([
        'visit_type' => $type, 'purpose' => 'x', 'checked_in_at' => $in, 'checked_out_at' => $out,
        'status' => $out ? 'checked_out' : 'checked_in',
    ]);
    $this->travelTo('2026-12-15 12:00:00');

    $visit('vehicles', '2026-11-01 08:00', '2026-11-01 10:00');
    $visit('vehicles', '2026-11-02 08:00', '2026-11-02 09:00');
    $visit('visitors', '2026-11-02 23:30', null);
    $visit('vehicles', '2026-12-14 08:00', null);
    Alert::create(['type' => 'overstay', 'severity' => 'high', 'message' => 'x', 'resolved' => false]);
    Alert::create(['type' => 'overstay', 'severity' => 'high', 'message' => 'y', 'resolved' => true]);

    $stats = fn (string $query) => asUser($this->guard)->getJson("/api/v1/security/reports/statistics?{$query}")->assertOk()->json();
    $now = ['VehiclesOnSite' => 1, 'VisitorsOnSite' => 1, 'PendingCheckouts' => 2, 'ActiveAlerts' => 1];

    expect($stats('from=2026-11-01&to=2026-11-02'))->toMatchArray([
        'VehiclesInPeriod' => 2, 'VisitorsInPeriod' => 1, 'TotalCheckouts' => 2, 'AverageStayMinutes' => 90,
    ] + $now);
    expect($stats('from=2026-11-02T00:00:00%2B03:00&to=2026-11-02T11:00:00%2B03:00'))->toMatchArray([
        'VehiclesInPeriod' => 1, 'VisitorsInPeriod' => 0, 'TotalCheckouts' => 0, 'AverageStayMinutes' => null,
    ]);
    expect($stats('days=7'))->toMatchArray(['VehiclesInPeriod' => 1, 'VisitorsInPeriod' => 0, 'TotalCheckouts' => 0] + $now);
});

test('a bad report period is explained instead of crashing', function (string $query) {
    asUser($this->guard)->getJson("/api/v1/security/reports/statistics?{$query}")->assertUnprocessable();
})->with(['days=abc', 'from=2026-11-02&to=2026-11-01', 'from=2026-11-02']);
