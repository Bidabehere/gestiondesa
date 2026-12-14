<?php

use App\Enums\PlatformRole;
use App\Models\User;
use App\Notifications\VerificationCode;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    Notification::fake();

    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));

    $user = User::query()->where('email', 'test@example.com')->sole();
    expect($user->email_verified_at)->toBeNull()
        ->and($user->platform_role)->toBe(PlatformRole::User);
    Notification::assertSentToTimes($user, VerificationCode::class, 1);
});

