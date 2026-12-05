<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Source URL
    |--------------------------------------------------------------------------
    |
    | The Cloudflare API endpoint that returns the current IPv4 and IPv6
    | ranges of the Cloudflare network. It does not require an API token.
    |
    */

    'url' => 'https://api.cloudflare.com/client/v4/ips',

    /*
    |--------------------------------------------------------------------------
    | Storage Path
    |--------------------------------------------------------------------------
    |
    | The location where the updated list is stored locally. Until the list
    | is updated for the first time, the list bundled with the package is
    | used. The path should be writable by the user running the scheduler.
    |
    */

    'storage' => storage_path('framework/cloudflare_proxies.json'),

];
