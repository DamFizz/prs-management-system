<?php

return [
    /*
    | Emergency admin recovery. Set ADMIN_FORCE_RESET=true on the host and redeploy: the account
    | ADMIN_EMAIL gets the password ADMIN_PASSWORD (active, admin role, no forced change).
    | Remove ADMIN_FORCE_RESET afterwards, otherwise the password is reset on every restart.
    */
    'admin_recovery' => [
        'enabled' => filter_var(env('ADMIN_FORCE_RESET', false), FILTER_VALIDATE_BOOL),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
        'name' => env('ADMIN_NAME', 'PRS Admin'),
    ],
];
