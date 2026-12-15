<?php

use App\Models\User;
use App\Models\Vehicles;
use App\Models\Visit;
use App\Models\Visitors;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function visitorData(array $with = []): array
{
    return $with + [
        'full_name' => 'Alice First', 'phone_number' => '0700000001',
        'purpose' => 'Meeting', 'person_to_visit' => 'Manager',
    ];
}

function vehicleData(array $with = []): array
{
    return $with + [
        'plate_number' => 'KBZ-1', 'vehicle_type' => 'truck', 'make' => 'Isuzu', 'model' => 'FRR',
        'color' => 'White', 'vehicle_company' => 'Acme', 'purpose' => 'delivery',
        'driver_name' => 'Kofi', 'driver_phone' => '0711111111',
    ];
}

/** Checks a vehicle in with one goods line and returns the visit. */
function vehicleOnSite(User $user, bool $flagged = false): Visit
{
    asUser($user)->postJson('/api/v1/security/vehicles/check-in', vehicleData([
        'items' => [['description' => 'Seed', 'quantity' => 10]],
    ]))->assertCreated();

    $visit = Visit::latest('id')->first();
    $visit->goods_items()->update(['has_discrepancy' => $flagged]);

    return $visit;
}

function checkoutData(Visit $visit, bool $flagged, array $with = []): array
{
    return $with + [
        'goods_verified' => true, 'weight_checked' => false, 'photo_documented' => false,
        'items' => [['id' => $visit->goods_items()->value('id'), 'has_discrepancy' => $flagged]],
    ];
}

beforeEach(function () {
    $this->guard = userWithRole('security');
});

// ------------------------------------------------------------------ visitors

test('visitor check-out succeeds and keeps the notes', function () {
    $id = asUser($this->guard)->postJson('/api/v1/security/visitors/check-in', visitorData())
        ->assertCreated()->json('visit.id');

    asUser($this->guard)->postJson("/api/v1/security/visitors/check-out/{$id}", ['notes' => 'Returned badge'])
        ->assertOk()
        ->assertJsonPath('visit.status', 'checked_out')
        ->assertJsonPath('visit.checked_out_by_name', $this->guard->full_name);

    expect(Visit::find($id))->status->toBe('checked_out')->notes->toBe('Returned badge');
    asUser($this->guard)->getJson('/api/v1/security/visitors/getchecked')->assertJsonPath('count', 0);
});

test('visitors without an ID are kept apart', function () {
    foreach ([visitorData(), visitorData(['full_name' => 'Bob Second', 'phone_number' => '0700000002'])] as $data) {
        asUser($this->guard)->postJson('/api/v1/security/visitors/check-in', $data)
            ->assertCreated()
            ->assertJsonPath('visit.visitor.full_name', $data['full_name']);
    }
});

test('two visitors sharing a phone are kept apart', function () {
    asUser($this->guard)->postJson('/api/v1/security/visitors/check-in', visitorData())->assertCreated();
    asUser($this->guard)->postJson('/api/v1/security/visitors/check-in', visitorData(['full_name' => 'Bob Second']))
        ->assertCreated()
        ->assertJsonPath('visit.visitor.full_name', 'Bob Second');
});

test('a returning visitor is recognised and cannot be checked in twice', function (array $identity) {
    $data = visitorData($identity);
    $id = asUser($this->guard)->postJson('/api/v1/security/visitors/check-in', $data)->assertCreated()->json('visit.id');
    asUser($this->guard)->postJson('/api/v1/security/visitors/check-in', $data)->assertStatus(400);

    asUser($this->guard)->postJson("/api/v1/security/visitors/check-out/{$id}")->assertOk();
    asUser($this->guard)->postJson('/api/v1/security/visitors/check-in', $data)->assertCreated();

    expect(Visitors::count())->toBe(1);
})->with(['without ID' => [[]], 'with ID' => [['ID_number' => 'ID-9']]]);

test('a group of visitors can be checked in', function () {
    $members = [['name' => 'Carol', 'phone_number' => '0700000003']];

    asUser($this->guard)->postJson('/api/v1/security/visitors/check-in', visitorData(['members' => $members]))
        ->assertCreated()
        ->assertJsonPath('visit.members', $members);
});

// ------------------------------------------------------------------ vehicles

test('a new vehicle can be checked in, and missing details are explained', function () {
    asUser($this->guard)->postJson('/api/v1/security/vehicles/check-in', vehicleData(['color' => null]))
        ->assertJsonValidationErrors('color');
    asUser($this->guard)->postJson('/api/v1/security/vehicles/check-in', vehicleData(['purpose' => null]))
        ->assertJsonValidationErrors('purpose');
    expect(Vehicles::count())->toBe(0);

    asUser($this->guard)->postJson('/api/v1/security/vehicles/check-in', vehicleData())->assertCreated();
});

test('a known plate needs no extra vehicle details', function () {
    Vehicles::create(['plate_number' => 'KBZ-1', 'vehicle_type' => 'truck', 'make' => 'Isuzu', 'model' => 'FRR', 'color' => 'White', 'company' => 'Acme']);

    asUser($this->guard)->postJson('/api/v1/security/vehicles/check-in', vehicleData([
        'make' => null, 'model' => null, 'color' => null, 'vehicle_company' => null,
    ]))->assertCreated();
});

test('a vehicle cannot leave through visitor check-out', function () {
    $visit = vehicleOnSite($this->guard);

    asUser($this->guard)->postJson("/api/v1/security/visitors/check-out/{$visit->id}")->assertUnprocessable();
    expect($visit->fresh()->checked_out_at)->toBeNull();
});

test('check-out records the checks as given and stores the outgoing way bill', function () {
    $visit = vehicleOnSite($this->guard);

    asUser($this->guard)->postJson("/api/v1/security/vehicles/check-out/{$visit->id}", checkoutData($visit, false, [
        'leaving_with_waybill' => true,
        'waybill_details' => ['way_bill_number' => 'WB-7', 'company' => 'kijani', 'quantity' => 2.5, 'destination' => 'Kitale'],
    ]))->assertOk();

    expect($visit->fresh())
        ->weight_checked->toBeFalsy()
        ->photo_documented->toBeFalsy()
        ->discrepancy_approved_by->toBeNull();

    asUser($this->guard)->getJson('/api/v1/security/check-out/history')
        ->assertJsonPath('records.0.leaving_with_waybill', true)
        ->assertJsonPath('records.0.waybill_details.way_bill_number', 'WB-7')
        ->assertJsonPath('records.0.waybill_details.company', 'kijani')
        ->assertJsonPath('records.0.waybill_details.quantity', 2.5);
});

// ------------------------------------------------------------------ discrepancy approval

test('a guard needs a supervisor login to release goods with a discrepancy', function () {
    $visit = vehicleOnSite($this->guard);
    $supervisor = userWithRole('supervisor');
    $url = "/api/v1/security/vehicles/check-out/{$visit->id}";
    $withLogin = fn (User $user, string $password = 'password') => checkoutData($visit, true, [
        'supervisor_email' => $user->email, 'supervisor_password' => $password,
    ]);

    asUser($this->guard)->postJson($url, checkoutData($visit, true))->assertUnprocessable();
    asUser($this->guard)->postJson($url, $withLogin($supervisor, 'wrong'))->assertUnprocessable();
    asUser($this->guard)->postJson($url, $withLogin($this->guard))->assertUnprocessable();
    asUser($this->guard)->postJson($url, $withLogin(userWithRole('supervisor', ['status' => 'inactive'])))->assertUnprocessable();
    expect($visit->fresh()->checked_out_at)->toBeNull();

    asUser($this->guard)->postJson($url, $withLogin($supervisor))->assertOk();
    expect($visit->fresh())
        ->discrepancy_approved_by->toBe($supervisor->id)
        ->checked_out_by->toBe($this->guard->id)
        ->has_discrepancies->toBeTruthy();

    asUser($this->guard)->getJson('/api/v1/security/check-out/history')
        ->assertJsonPath('records.0.discrepancy_approved_by_name', $supervisor->full_name);
});

test('a supervisor approves their own check-out without logging in again', function () {
    $supervisor = userWithRole('supervisor');
    $visit = vehicleOnSite($supervisor);

    asUser($supervisor)->postJson("/api/v1/security/vehicles/check-out/{$visit->id}", checkoutData($visit, true))->assertOk();
    expect($visit->fresh()->discrepancy_approved_by)->toBe($supervisor->id);
});

test('supervisor passwords cannot be guessed through check-out', function () {
    $visit = vehicleOnSite($this->guard);
    $supervisor = userWithRole('supervisor');
    $try = fn (string $password) => asUser($this->guard)->postJson("/api/v1/security/vehicles/check-out/{$visit->id}", checkoutData($visit, true, [
        'supervisor_email' => $supervisor->email, 'supervisor_password' => $password,
    ]));

    foreach (range(1, 5) as $_) {
        $try('wrong')->assertUnprocessable();
    }
    $try('password')->assertTooManyRequests();
});

test('a guard cannot get round approval by clearing or deleting the flagged item', function () {
    $visit = vehicleOnSite($this->guard, flagged: true);
    $itemId = $visit->goods_items()->value('id');
    $clear = ['id' => $visit->id, 'goods_verified' => true, 'items' => [['id' => $itemId, 'has_discrepancy' => false]]];

    asUser($this->guard)->postJson("/api/v1/security/vehicles/check-out/{$visit->id}", checkoutData($visit, false))->assertUnprocessable();
    asUser($this->guard)->postJson('/api/v1/security/goods/verify', $clear)->assertForbidden();
    asUser($this->guard)->deleteJson("/api/v1/security/goods/items/{$itemId}")->assertForbidden();
    expect($visit->goods_items()->first()->has_discrepancy)->toBeTrue();

    asUser(userWithRole('supervisor'))->postJson('/api/v1/security/goods/verify', $clear)->assertOk();
    expect($visit->goods_items()->first()->has_discrepancy)->toBeFalse();
});

test('verifying goods leaves checks and notes it was not given alone', function () {
    $visit = vehicleOnSite($this->guard);
    $visit->update(['notes' => 'Keep me']);

    asUser($this->guard)->postJson('/api/v1/security/goods/verify', ['id' => $visit->id, 'goods_verified' => true])->assertOk();

    expect($visit->fresh())
        ->goods_verified->toBeTruthy()
        ->weight_checked->toBeFalsy()
        ->photo_documented->toBeFalsy()
        ->notes->toBe('Keep me');
});
