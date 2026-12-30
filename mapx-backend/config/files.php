<?php

return [
    /*
    |--------------------------------------------------------------------------
    | MAP X Secure ECU File Exchange Configuration
    |--------------------------------------------------------------------------
    */

    // Filesystem disk configured in config/filesystems.php (MinIO/S3 in Docker).
    'disk' => env('ORDER_FILES_DISK_NAME', 'order_files'),

    // Maximum upload size in kilobytes (default: 50 MB).
    'max_size_kb' => (int) env('MAPX_MAX_FILE_SIZE_KB', 51200),

    // Allowed ECU/archive file extensions (lowercase, without leading dots).
    'allowed_extensions' => array_values(array_filter(array_map(
        fn (string $ext) => strtolower(ltrim(trim($ext), '.')),
        explode(',', (string) env(
            'MAPX_ALLOWED_FILE_EXTENSIONS',
            'bin,ori,mod,ecu,hex,s19,ols,kp,map,zip,rar,7z,dat,fls,mpc,epr'
        )),
    ))),

    // Lifetime of temporary signed download URLs in minutes.
    'signed_url_ttl_minutes' => (int) env('MAPX_SIGNED_URL_TTL_MINUTES', 10),
];
