<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Google AdSense
    |--------------------------------------------------------------------------
    |
    | Ads are gated per request by App\Support\AdPolicy: only the public pages
    | listed there ever load the adsbygoogle loader. Leave this off in local
    | and testing so no ad script touches a development database.
    |
    */

    'enabled' => env('ADSENSE_ENABLED', false),

    'client' => env('ADSENSE_CLIENT_ID', ''),

    'slot' => env('ADSENSE_SLOT_ID', ''),

];
