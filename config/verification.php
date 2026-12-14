<?php

return [
    'expires_minutes' => env('VERIFICATION_CODE_EXPIRES_MINUTES', 10),
    'max_attempts' => env('VERIFICATION_CODE_MAX_ATTEMPTS', 5),
    'resend_seconds' => env('VERIFICATION_CODE_RESEND_SECONDS', 60),
    'hourly_attempts' => env('VERIFICATION_CODE_HOURLY_ATTEMPTS', 25),
    'hourly_sends' => env('VERIFICATION_CODE_HOURLY_SENDS', 5),
];
