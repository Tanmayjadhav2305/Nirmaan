<?php

return [

    /*
    | How long a signed-in device stays signed in, regardless of activity.
    | Web uses a session cookie; the mobile app uses a bearer token.
    */
    'web_session_hours' => (int) env('AUTH_WEB_SESSION_HOURS', 12),
    'mobile_token_days' => (int) env('AUTH_MOBILE_TOKEN_DAYS', 30),

    /*
    | Failed sign-ins before an account is locked, and for how long.
    */
    'lockout_attempts' => (int) env('AUTH_LOCKOUT_ATTEMPTS', 5),
    'lockout_minutes' => (int) env('AUTH_LOCKOUT_MINUTES', 15),

    'password_min_length' => (int) env('AUTH_PASSWORD_MIN_LENGTH', 8),

    /*
    | Check new passwords against known data breaches (haveibeenpwned.com,
    | k-anonymity: only a hash prefix leaves the server).
    */
    'password_check_breaches' => (bool) env('AUTH_PASSWORD_CHECK_BREACHES', env('APP_ENV') === 'production'),

    'login_history_days' => (int) env('AUTH_LOGIN_HISTORY_DAYS', 180),

];
