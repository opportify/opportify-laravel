<?php

return [

    /*
    |--------------------------------------------------------------------------
    | API key
    |--------------------------------------------------------------------------
    |
    | Your secret Opportify API key, sent only in the `x-opportify-token`
    | header. Keep it in your .env file, never in code.
    |
    */

    'api_key' => env('OPPORTIFY_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Timeout
    |--------------------------------------------------------------------------
    |
    | Seconds to wait for the Opportify API.
    |
    */

    'timeout' => (float) env('OPPORTIFY_TIMEOUT', 3),

];
