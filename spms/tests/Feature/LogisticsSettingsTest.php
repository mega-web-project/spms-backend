<?php

use App\Mail\VehicleMovementMail;
use App\Models\Alert;
use App\Models\Drivers;
use App\Models\VehicleMovement;
use App\Models\Vehicles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

const LOGISTICS_SETTINGS = '/api/v1/logistics/settings';
const LOGISTICS_CONTACT = '/api/v1/logistics/contact';

function vehicleRequest(): array
{
    return [
        'requester_name' => 'Hana Head', 'requester_email' => 'hana@example.com', 'department' => 'Production',
        'contact_phone' => '+254 712 345 678', 'purposes' => ['goods'], 'purpose' => 'Collect seed samples',
        'destination' => 'Nakuru depot', 'trip_type' => 'out_of_town', 'passengers' => [],
        'planned_departure_at' => now()->addHour()->toISOString(), 'planned_return_at' => now()->addHours(5)->toISOString(),
    ];
}

beforeEach(function () {
    Mail::fake();
    $this->logistics = userWithRole('logistics');
});

test('only logistics opens the logistics settings', function (string $role, int $status) {
    $user = userWithRole($role);

    asUser($user)->getJson(LOGISTICS_SETTINGS)->assertStatus($status);
    asUser($user)->putJson(LOGISTICS_SETTINGS, ['late_return_minutes' => 60])->assertStatus($status);
})->with([['logistics', 200], ['admin', 403], ['supervisor', 403], ['security', 403], ['warehouse', 403], ['safety_officer', 403]]);

test('signed-out people only get the contact number', function () {
    asGuest()->getJson(LOGISTICS_SETTINGS)->assertUnauthorized();
    asGuest()->putJson(LOGISTICS_SETTINGS, ['whatsapp' => '+254712345678'])->assertUnauthorized();
    asGuest()->getJson(LOGISTICS_CONTACT)->assertOk()->assertExactJson(['whatsapp' => null]);

    asUser($this->logistics)->putJson(LOGISTICS_SETTINGS, ['whatsapp' => '+254 (712) 345-678'])->assertOk();
    asGuest()->getJson(LOGISTICS_CONTACT)->assertExactJson(['whatsapp' => '254712345678']);
});

test('settings start with both emails on and the configured late time', function () {
    config(['app.late_return_minutes' => 45]);

    asUser($this->logistics)->getJson(LOGISTICS_SETTINGS)->assertExactJson([
        'email_new_requests' => true, 'email_cancelled_trips' => true, 'whatsapp' => null, 'late_return_minutes' => 45,
    ]);
});

test('saving one setting leaves the others alone, and the number can be cleared', function () {
    asUser($this->logistics)->putJson(LOGISTICS_SETTINGS, ['whatsapp' => '00254712345678', 'late_return_minutes' => 60])->assertOk();
    asUser($this->logistics)->putJson(LOGISTICS_SETTINGS, ['email_new_requests' => false])
        ->assertJsonPath('settings', ['email_new_requests' => false, 'email_cancelled_trips' => true, 'whatsapp' => '254712345678', 'late_return_minutes' => 60]);
    asUser($this->logistics)->putJson(LOGISTICS_SETTINGS, ['whatsapp' => null])
        ->assertJsonPath('settings.whatsapp', null)
        ->assertJsonPath('settings.late_return_minutes', 60);
});

test('settings that would not work are refused', function (array $settings) {
    asUser($this->logistics)->putJson(LOGISTICS_SETTINGS, $settings)->assertJsonValidationErrors(array_key_first($settings));
})->with([
    'a local number' => [['whatsapp' => '0712345678']],
    'letters' => [['whatsapp' => '+254 call me 712345678']],
    'a short number' => [['whatsapp' => '+2547']],
    'a negative time' => [['late_return_minutes' => -1]],
    'no time' => [['late_return_minutes' => null]],
    'an unclear choice' => [['email_new_requests' => 'maybe']],
]);

test('each person chooses their own emails', function () {
    $colleague = userWithRole('logistics');
    asUser($this->logistics)->putJson(LOGISTICS_SETTINGS, ['email_new_requests' => false])->assertOk();

    asGuest()->postJson('/api/v1/vehicle-requests', vehicleRequest())->assertCreated();

    Mail::assertSent(VehicleMovementMail::class, 1);
    Mail::assertSent(VehicleMovementMail::class, fn ($mail) => $mail->hasTo($colleague->email));
});

test('emails about cancelled trips are a separate choice', function () {
    $off = userWithRole('logistics', ['email_cancelled_trips' => false]);
    $on = userWithRole('logistics', ['email_new_requests' => false]);
    $chit = VehicleMovement::create(vehicleRequest() + ['requested_by' => $this->logistics->id]);

    asUser($this->logistics)->patchJson("/api/v1/vehicle-movements/{$chit->id}/cancel")->assertOk();

    Mail::assertSent(VehicleMovementMail::class, 1);
    Mail::assertSent(VehicleMovementMail::class, fn ($mail) => $mail->hasTo($on->email) && ! $mail->hasTo($off->email));
});

test('the late alert follows the time logistics set', function () {
    $vehicle = Vehicles::create(['plate_number' => 'KDA-1', 'vehicle_type' => 'van', 'make' => 'Toyota', 'model' => 'Hiace', 'color' => 'White', 'company' => 'Ours', 'is_company_vehicle' => true]);
    $driver = Drivers::create(['full_name' => 'Otieno', 'phone' => '0712345678', 'is_company_driver' => true]);
    VehicleMovement::create([
        'status' => 'out', 'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id,
        'planned_departure_at' => now()->subHours(5), 'planned_return_at' => now()->subMinutes(50),
    ] + vehicleRequest());

    asUser($this->logistics)->putJson(LOGISTICS_SETTINGS, ['late_return_minutes' => 60])->assertOk();
    $this->artisan('alerts:scan-overstay');
    expect(Alert::where('type', 'late_return')->count())->toBe(0);

    asUser($this->logistics)->putJson(LOGISTICS_SETTINGS, ['late_return_minutes' => 30])->assertOk();
    $this->artisan('alerts:scan-overstay');
    expect(Alert::where('type', 'late_return')->count())->toBe(1);
});
