<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        // Public Backblaze B2 bucket for broadcast message images (S3 API).
        // The upload key has no delete right; an S3 delete only hides a file
        // (the bucket keeps every version), so images in sent emails can be restored.
        'broadcast_images' => [
            'driver' => 's3',
            'key' => env('BROADCAST_IMAGES_B2_KEY_ID'),
            'secret' => env('BROADCAST_IMAGES_B2_APPLICATION_KEY'),
            'region' => env('BROADCAST_IMAGES_B2_REGION', 'us-west-001'),
            'bucket' => env('BROADCAST_IMAGES_B2_BUCKET', 'nbbc-bridge-email-images'),
            'endpoint' => env('BROADCAST_IMAGES_B2_ENDPOINT', 'https://s3.us-west-001.backblazeb2.com'),
            'url' => env('BROADCAST_IMAGES_URL', 'https://f001.backblazeb2.com/file/nbbc-bridge-email-images'),
            'use_path_style_endpoint' => false,
            // B2 accepts an object ACL only when it matches the bucket's (public).
            'visibility' => 'public',
            'throw' => true,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
