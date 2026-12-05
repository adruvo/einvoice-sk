<?php

declare(strict_types=1);

return [
    // Access to your provider (digitálny poštár) through the SAPI-SK standard.
    'sapi' => [
        'url' => env('EINVOICE_SAPI_URL'),
        'client_id' => env('EINVOICE_SAPI_CLIENT_ID'),
        'client_secret' => env('EINVOICE_SAPI_CLIENT_SECRET'),
    ],
];
