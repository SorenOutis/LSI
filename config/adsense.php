<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Google AdSense
    |--------------------------------------------------------------------------
    |
    | Ads are gated per request by App\Support\AdPolicy: only the public content
    | pages listed there ever load the adsbygoogle loader. Leave this off in local
    | and testing so no ad script touches a development database. A malformed
    | client id disables the loader; run `php artisan adsense:check` to validate
    | the id against public/ads.txt before enabling ads. Super admins can pause
    | ads independently of this switch from the AdSense page in the admin panel.
    |
    */

    'enabled' => env('ADSENSE_ENABLED', false),

    'client' => env('ADSENSE_CLIENT_ID', ''),

    'slot' => env('ADSENSE_SLOT_ID', ''),

];
