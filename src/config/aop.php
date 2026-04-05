<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Spray AOP Enable/Disable
    |--------------------------------------------------------------------------
    |
    | Here you can enable or disable the entire AOP engine. If disabled,
    | no proxies will be generated or resolved by the container.
    |
    */
    'enabled' => env('SPRAY_AOP_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Proxy Storage Path
    |--------------------------------------------------------------------------
    |
    | This is the relative path within your Laravel storage directory where
    | the generated proxy classes will be stored.
    |
    */
    'storage_path' => 'framework/aop/proxies',

    /*
    |--------------------------------------------------------------------------
    | Scan Paths
    |--------------------------------------------------------------------------
    |
    | These are the directories the 'aop:cache' command will scan to find 
    | classes decorated with Aspect attributes.
    |
    */
    'scan_paths' => [
        app_path(),
    ],

    /*
    |--------------------------------------------------------------------------
    | Automatic Generation
    |--------------------------------------------------------------------------
    |
    | When set to true, the engine will attempt to generate a proxy on-the-fly 
    | if it doesn't exist. For production, it's recommended to set this to false 
    | and use the 'aop:cache' command.
    |
    */
    'auto_generate' => env('SPRAY_AOP_AUTO_GEN', true),
];
