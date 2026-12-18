<?php

return [

    /*
    |--------------------------------------------------------------------------
    | API Token Lifetime
    |--------------------------------------------------------------------------
    |
    | Number of hours a kader API token stays valid after login. Use 0 to
    | disable expiration. Sessions can also be revoked immediately with
    | POST /api/logout.
    |
    */

    'token_expiration_hours' => (int) env('API_TOKEN_EXPIRATION_HOURS', 12),

];
