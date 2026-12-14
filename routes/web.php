<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use App\Services\EmailVerificationCodes;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use App\Http\Controllers\CompanyContextController;

Route::inertia('/', 'welcome')->name('home');

Route::middleware('auth')->group(function () {
    Route::get('/email/verify', function (Request $request) {
        return $request->user()->hasVerifiedEmail()
            ? redirect()->route('dashboard')
            : Inertia::render('auth/verify-email', ['status' => session('status')]);
    })->name('verification.notice');

    Route::post('/email/verify', function (Request $request, EmailVerificationCodes $codes) {
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^[0-9]{6}$/']]);
        if (! $codes->verify($request->user(), $data['code'])) {
            throw ValidationException::withMessages(['code' => 'El código es inválido, venció o agotó sus intentos.']);
        }
        return redirect()->route('dashboard');
    })->name('verification.code');

    Route::post('/email/verification-notification', function (Request $request, EmailVerificationCodes $codes) {
        $codes->send($request->user());
        return back()->with('status', 'verification-code-sent');
    })->name('verification.send');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [CompanyContextController::class, 'dashboard'])->name('dashboard');
    Route::post('companies/select', [CompanyContextController::class, 'select'])->name('companies.select');
    Route::post('companies', [CompanyContextController::class, 'create'])->name('companies.store');
    Route::patch('companies/active', [CompanyContextController::class, 'rename'])->name('companies.rename');
    Route::post('companies/invitations', [CompanyContextController::class, 'invite'])->name('companies.invitations.store');
    Route::post('invitations/{invitation}/accept', [CompanyContextController::class, 'acceptInvitation'])->name('invitations.accept');
    Route::get('platform', [CompanyContextController::class, 'platform'])->name('platform');
});

require __DIR__.'/settings.php';
