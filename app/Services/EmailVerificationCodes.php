<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\VerificationCode;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmailVerificationCodes
{
    private function digest(User $user, string $code): string
    {
        return hash_hmac('sha256', $user->id.'|'.$user->email.'|'.$code, config('app.key'));
    }

    public function send(User $user): void
    {
        $code = DB::transaction(function () use ($user) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($user->hasVerifiedEmail()) {
                return null;
            }
            $existing = DB::table('email_verification_codes')->where('user_id', $user->id)->first();
            $now = now();
            $newWindow = ! $existing || $now->diffInSeconds($existing->window_started_at, true) >= 3600;
            if ($existing && $now->lt(\Illuminate\Support\Carbon::parse($existing->sent_at)->addSeconds((int) config('verification.resend_seconds')))) {
                throw ValidationException::withMessages(['code' => 'Esperá antes de solicitar otro código.']);
            }
            if (! $newWindow && $existing->total_sends >= config('verification.hourly_sends')) {
                throw ValidationException::withMessages(['code' => 'Alcanzaste el límite de envíos. Intentá más tarde.']);
            }
            $code = sprintf('%06d', random_int(0, 999999));
            while ($existing && $existing->email === $user->email && hash_equals($existing->code_hash, $this->digest($user, $code))) {
                $code = sprintf('%06d', random_int(0, 999999));
            }
            DB::table('email_verification_codes')->updateOrInsert(['user_id' => $user->id], [
                'email' => $user->email,
                'code_hash' => $this->digest($user, $code),
                'expires_at' => $now->copy()->addMinutes((int) config('verification.expires_minutes')),
                'sent_at' => $now,
                'attempts' => 0,
                'total_attempts' => $newWindow ? 0 : $existing->total_attempts,
                'total_sends' => $newWindow ? 1 : $existing->total_sends + 1,
                'window_started_at' => $newWindow ? $now : $existing->window_started_at,
            ]);
            return $code;
        });

        if ($code !== null) {
            $user->notify(new VerificationCode($code));
        }
    }

    public function verify(User $user, string $code): bool
    {
        $verified = DB::transaction(function () use ($user, $code) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($user->hasVerifiedEmail()) {
                return false;
            }
            $record = DB::table('email_verification_codes')->where('user_id', $user->id)->first();
            if (! $record || $record->email !== $user->email || now()->gte($record->expires_at)) {
                return false;
            }
            $newWindow = now()->diffInSeconds($record->window_started_at, true) >= 3600;
            $totalAttempts = $newWindow ? 0 : $record->total_attempts;
            if ($record->attempts >= config('verification.max_attempts') || $totalAttempts >= config('verification.hourly_attempts')) {
                return false;
            }
            if (! hash_equals($record->code_hash, $this->digest($user, $code))) {
                DB::table('email_verification_codes')->where('user_id', $user->id)->update([
                    'attempts' => $record->attempts + 1,
                    'total_attempts' => $totalAttempts + 1,
                    'total_sends' => $newWindow ? 0 : $record->total_sends,
                    'window_started_at' => $newWindow ? now() : $record->window_started_at,
                ]);
                return false;
            }
            $user->markEmailAsVerified();
            DB::table('email_verification_codes')->where('user_id', $user->id)->delete();
            return true;
        });
        if ($verified) {
            event(new Verified($user->refresh()));
        }
        return $verified;
    }
}
