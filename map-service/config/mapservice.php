<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Import root
    |--------------------------------------------------------------------------
    |
    | The admin "Import" page lists map package folders found under this
    | folder (the Blender pipeline's work folder by default). Only folders
    | inside it can be imported from the browser.
    |
    */

    'import_root' => env('MAP_IMPORT_ROOT', base_path('../tools/blender/work')),

    /*
    |--------------------------------------------------------------------------
    | Signed file links
    |--------------------------------------------------------------------------
    |
    | Minutes a floor model, plan image or annotation image link stays valid.
    | API clients receive these links instead of needing the key in a browser.
    |
    */

    'signed_url_minutes' => (int) env('MAP_SIGNED_URL_MINUTES', 120),

    /*
    |--------------------------------------------------------------------------
    | API rate limit
    |--------------------------------------------------------------------------
    |
    | Requests per minute allowed for one API key.
    |
    */

    'api_per_minute' => (int) env('MAP_API_PER_MINUTE', 120),

    /*
    |--------------------------------------------------------------------------
    | Time zone of opening hours
    |--------------------------------------------------------------------------
    |
    | The time zone opening hours of signs, advertisements, doors and
    | facilities are read in when a mall has none of its own (Maps page).
    |
    */

    'timezone' => env('MAP_TIMEZONE', 'Asia/Dhaka'),

    /*
    |--------------------------------------------------------------------------
    | QR checkpoint address
    |--------------------------------------------------------------------------
    |
    | What a printed QR code opens: a page of the Smart Mall app that asks
    | this service where the code hangs. {mall} is the mall slug and {slug}
    | the checkpoint's random public slug.
    |
    */

    'qr_url' => env('MAP_QR_URL', 'http://127.0.0.1:8000/malls/{mall}/map/qr/{slug}'),

    /*
    |--------------------------------------------------------------------------
    | Embedded map
    |--------------------------------------------------------------------------
    |
    | Minutes a signed embed link may be opened (the app creates one per page
    | view), and minutes the opened page may keep asking for routes.
    |
    */

    'embed_link_minutes' => (int) env('MAP_EMBED_LINK_MINUTES', 15),

    'embed_session_minutes' => (int) env('MAP_EMBED_SESSION_MINUTES', 240),

    /*
    |--------------------------------------------------------------------------
    | End points
    |--------------------------------------------------------------------------
    |
    | How far (metres) an end point may be from the nearest walkway, and the
    | Smart Mall app's map page that the admin page links each key to.
    |
    */

    'end_point_link_max_m' => (float) env('MAP_END_POINT_LINK_MAX_M', 6.0),

    'app_map_url' => env('MAP_APP_MAP_URL', 'http://127.0.0.1:8000/malls/{mall}/map'),

];
