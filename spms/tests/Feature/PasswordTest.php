<?php

use App\Mail\ResetLinkMail;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.frontend_url' => 'https://spms.test/']);
    Mail::fake();
});

/** Asks for a reset link and returns the query values in the emailed link. */
function emailedResetLink(User $user): array
{
    asGuest()->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();

    $url = Mail::sent(ResetLinkMail::class)->last()->resetUrl;
    parse_str(parse_url($url, PHP_URL_QUERY), $query);

    expect($url)->toStartWith('https://spms.test/reset-password?');

    return $query;
}

function newPassword(array $link, string $password = 'brand-new-pass'): array
{
    return $link + ['password' => $password, 'password_confirmation' => $password];
}

test('a forgotten password can be reset from the emailed link, once', function () {
    $user = userWithRole('security', ['email' => 'guard+night@spms.test']);
    $session = $user->createToken('old')->plainTextToken;
    $link = emailedResetLink($user);

    expect($link['email'])->toBe('guard+night@spms.test');
    Mail::assertSent(ResetLinkMail::class, fn ($mail) => $mail->hasTo($user->email)
        && str_contains($mail->render(), $user->full_name)
        && str_contains(html_entity_decode($mail->render()), $mail->resetUrl));

    asGuest()->postJson('/api/v1/auth/reset-password', newPassword($link))->assertOk();

    asToken($session)->getJson('/api/user')->assertUnauthorized();
    asGuest()->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertUnauthorized();
    asGuest()->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'brand-new-pass'])->assertOk();

    asGuest()->postJson('/api/v1/auth/reset-password', newPassword($link, 'another-pass'))->assertStatus(400);
});

test('the reset answer is the same for unknown and deactivated accounts, and nothing is emailed', function () {
    $active = asGuest()->postJson('/api/v1/auth/forgot-password', ['email' => userWithRole('security')->email]);
    Mail::assertSentCount(1);

    $inactive = userWithRole('security', ['status' => 'inactive']);

    foreach (['nobody@spms.test', $inactive->email] as $email) {
        $answer = asGuest()->postJson('/api/v1/auth/forgot-password', ['email' => $email])->assertOk();
        expect($answer->json())->toBe($active->json());
    }

    Mail::assertSentCount(1);
});

test('a wrong reset token is refused', function () {
    $user = userWithRole('security');
    $link = emailedResetLink($user);

    asGuest()->postJson('/api/v1/auth/reset-password', newPassword(['token' => 'wrong'] + $link))->assertStatus(400);
    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('the reset works in a browser that is still signed in', function () {
    $user = userWithRole('security');
    $link = emailedResetLink($user);

    asUser($user)->postJson('/api/v1/auth/reset-password', newPassword($link))->assertOk()->assertJsonPath('success', true);
});

test('without a web address, reset says it is not set up', function () {
    config(['app.frontend_url' => null]);

    asGuest()->postJson('/api/v1/auth/forgot-password', ['email' => userWithRole('security')->email])->assertStatus(503);
    Mail::assertNothingSent();
});

test('a signed-in user can change their password, which signs out their other devices', function () {
    $user = userWithRole('safety_officer');
    $other = $user->createToken('other')->plainTextToken;
    $mine = $user->createToken('mine')->plainTextToken;
    $data = ['current_password' => 'password', 'new_password' => 'brand-new-pass', 'new_password_confirmation' => 'brand-new-pass'];

    asGuest()->postJson('/api/v1/auth/change-password', $data)->assertUnauthorized();
    asToken($mine)->postJson('/api/v1/auth/change-password', ['current_password' => 'nope'] + $data)->assertStatus(400);
    asToken($mine)->postJson('/api/v1/auth/change-password', $data)->assertOk();

    asToken($mine)->getJson('/api/user')->assertOk();
    asToken($other)->getJson('/api/user')->assertUnauthorized();
    expect(Hash::check('brand-new-pass', $user->fresh()->password))->toBeTrue();
});

test('a login ends after 12 hours', function () {
    $token = userWithRole('security')->createToken('shift')->plainTextToken;

    $this->travel(11)->hours();
    asToken($token)->getJson('/api/user')->assertOk();

    $this->travel(2)->hours();
    asToken($token)->getJson('/api/user')->assertUnauthorized();
});

test('the first administrator gets a random password', function () {
    config(['app.admin_email' => 'boss@spms.test']);
    $this->seed(AdminSeeder::class);

    $admin = User::where('email', 'boss@spms.test')->sole();

    expect($admin->role)->toBe('admin')
        ->and($admin->isActive())->toBeTrue()
        ->and(Hash::check('Password123!', $admin->password))->toBeFalse();

    $this->seed(AdminSeeder::class);
    expect($admin->fresh()->password)->toBe($admin->password);
});
