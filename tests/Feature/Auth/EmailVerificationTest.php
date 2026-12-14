<?php

use App\Models\User;
use App\Notifications\VerificationCode;
use App\Services\EmailVerificationCodes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

test('registration code verifies the authenticated account and can only be used once', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();
    app(EmailVerificationCodes::class)->send($user);
    $code = Notification::sent($user, VerificationCode::class)->sole()->code;

    Route::middleware(['web', 'auth', 'verified'])->post('/test/company-creation', fn () => response()->noContent());
    $this->actingAs($user)->post('/test/company-creation')->assertRedirect(route('verification.notice'));
    $this->post(route('verification.code'), ['code' => $code])->assertRedirect(route('dashboard'));
    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();
    $this->post('/test/company-creation')->assertNoContent();
    $this->post(route('verification.code'), ['code' => $code])->assertSessionHasErrors('code');
});

test('leading zeros are accepted', function () {
    $user = User::factory()->unverified()->create();
    app(EmailVerificationCodes::class)->send($user);
    DB::table('email_verification_codes')->where('user_id', $user->id)->update([
        'code_hash' => hash_hmac('sha256', $user->id.'|'.$user->email.'|042781', config('app.key')),
    ]);
    $this->actingAs($user)->post(route('verification.code'), ['code' => '042781'])->assertRedirect(route('dashboard'));
    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();
});

test('resend respects cooldown and invalidates the previous code', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();
    app(EmailVerificationCodes::class)->send($user);
    $old = Notification::sent($user, VerificationCode::class)->sole()->code;
    $this->actingAs($user)->post(route('verification.send'))->assertSessionHasErrors('code');
    $this->travel(61)->seconds();
    $this->post(route('verification.send'))->assertSessionHas('status', 'verification-code-sent');
    $codes = Notification::sent($user, VerificationCode::class);
    $new = $codes->last()->code;
    if ($new !== $old) {
        $this->post(route('verification.code'), ['code' => $old])->assertSessionHasErrors('code');
    }
    $this->post(route('verification.code'), ['code' => $new])->assertRedirect(route('dashboard'));
});

test('expired codes and codes for a different email are rejected', function (string $condition) {
    Notification::fake();
    $user = User::factory()->unverified()->create();
    app(EmailVerificationCodes::class)->send($user);
    $code = Notification::sent($user, VerificationCode::class)->sole()->code;
    if ($condition === 'expired') {
        $this->travel(11)->minutes();
    } else {
        $user->update(['email' => 'changed@example.com']);
    }
    $this->actingAs($user)->post(route('verification.code'), ['code' => $code])->assertSessionHasErrors('code');
    expect($user->refresh()->hasVerifiedEmail())->toBeFalse();
})->with(['expired', 'changed email']);

test('five incorrect attempts lock a code', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();
    app(EmailVerificationCodes::class)->send($user);
    $code = Notification::sent($user, VerificationCode::class)->sole()->code;
    $wrong = $code === '000000' ? '000001' : '000000';
    $this->actingAs($user);
    for ($i = 0; $i < 5; $i++) {
        $this->post(route('verification.code'), ['code' => $wrong])->assertSessionHasErrors('code');
    }
    $this->post(route('verification.code'), ['code' => $code])->assertSessionHasErrors('code');
    expect($user->refresh()->hasVerifiedEmail())->toBeFalse();
});

test('old verification links are unavailable', function () {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user)->get('/email/verify/'.$user->id.'/'.sha1($user->email))->assertNotFound();
    expect($user->refresh()->hasVerifiedEmail())->toBeFalse();
});
