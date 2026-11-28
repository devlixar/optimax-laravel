<?php

return [

    /*
    | Your API key from https://optimax.devlixar.com/dashboard/api-keys
    | (Pro and Premium plans). Keep it in .env, never in code or the browser.
    */
    'api_key' => env('OPTIMAX_API_KEY'),

    /*
    | The Optimax API. Only change this for testing against another server.
    */
    'base_url' => env('OPTIMAX_URL', 'https://optimax.devlixar.com/api/v1'),

    /*
    | The website to crawl. Defaults to APP_URL; set it when the public site
    | lives on another address than this app (for example an admin panel
    | that manages a separate storefront).
    */
    'site_url' => env('OPTIMAX_SITE_URL', env('APP_URL')),

    /*
    | Where the finished sitemap is saved. public/sitemap.xml is served at
    | https://your-site/sitemap.xml, which is what Google expects.
    */
    'output_path' => env('OPTIMAX_OUTPUT_PATH', 'sitemap.xml'),   // relative to public/

    /*
    | Also write public/robots.txt with a "Sitemap:" line, only when the file
    | does not exist yet. An existing robots.txt is never changed.
    */
    'write_robots_txt' => env('OPTIMAX_WRITE_ROBOTS', false),

    /*
    | Seconds between status checks while waiting for a crawl, and the most
    | time the artisan command waits before giving up (the crawl keeps going;
    | run "php artisan optimax:sitemap --resume" later to save it).
    */
    'poll_seconds' => 5,
    'wait_timeout' => 3600,

    /*
    | HTTP timeout for each API call, in seconds.
    */
    'timeout' => 30,

    /*
    | Small JSON endpoints for the Vue component (@devlixar/optimax-vue):
    |   GET  {prefix}/status    last crawl, live progress, saves when finished
    |   POST {prefix}/generate  starts a new crawl
    | Protect them with your own admin login middleware.
    */
    'routes' => [
        'enabled'    => env('OPTIMAX_ROUTES', true),
        'prefix'     => env('OPTIMAX_ROUTE_PREFIX', 'optimax'),
        'middleware' => ['web', 'auth'],
    ],
];
