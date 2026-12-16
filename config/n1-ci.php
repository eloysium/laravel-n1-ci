<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Enable N+1 detection
    |--------------------------------------------------------------------------
    |
    | Turn this on in CI only (for example `N1_CI=true php artisan test`).
    | When enabled, lazy loading violations are recorded instead of thrown.
    |
    */

    'enabled' => (bool) env('N1_CI', false),

    /*
    |--------------------------------------------------------------------------
    | Report directory
    |--------------------------------------------------------------------------
    |
    | Each PHP process writes its own JSON report here when it exits. Relative
    | paths are resolved from the application's base path.
    |
    */

    'report_dir' => env('N1_CI_REPORT_DIR', 'build/n1-ci'),

];
