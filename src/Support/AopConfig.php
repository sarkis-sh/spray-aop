<?php

namespace Spray\Aop\Support;

/**
 * Class AopConfig
 *
 * This class serves as the central configuration registry for the Spray AOP package.
 * It encapsulates all filesystem paths, namespaces, and static metadata required 
 * by the scanning and generation engines, providing seamless integration with 
 * Laravel's configuration system.
 *
 * @package Spray\Aop\Support
 */
class AopConfig
{
    /**
     * The root namespace for all Spray AOP internal classes.
     */
    public const BASE_NAMESPACE = "Spray\\Aop\\";

    /**
     * The dedicated namespace where generated proxy classes will reside.
     */
    public const PROXY_NAMESPACE = self::BASE_NAMESPACE . "Proxies";

    /**
     * The default relative storage path for generated proxy files 
     * within the Laravel storage directory.
     */
    public const DEFAULT_PROXY_PATH = 'framework/aop/proxies';

    /**
     * The absolute filesystem path to the template stubs directory.
     */
    public const STUB_PATH = __DIR__ . '/../Stubs/';

    /**
     * Determine if the AOP engine is globally enabled.
     * * When disabled, the ServiceProvider will skip interception entirely,
     * ensuring no overhead on the Laravel container.
     *
     * @return bool
     */
    public static function isEnabled(): bool
    {
        return (bool) config('spray-aop.enabled', true);
    }

    /**
     * Resolve and return the full absolute filesystem path for proxy storage.
     * * It merges the user-defined 'storage_path' from the config with Laravel's 
     * storage_path() helper to ensure environment compatibility.
     *
     * @return string Absolute path to the proxies directory.
     */
    public static function getProxyPath(): string
    {
        $path = config('spray-aop.storage_path', self::DEFAULT_PROXY_PATH);
        return storage_path($path);
    }

    /**
     * Retrieve the list of application paths to be scanned for Aspects.
     * * This is used by the 'aop:cache' command to discover classes decorated 
     * with Aspect attributes. Defaults to the standard Laravel app_path().
     *
     * @return array<string> List of absolute directory paths.
     */
    public static function getScanPaths(): array
    {
        return (array) config('spray-aop.scan_paths', [app_path()]);
    }

    /**
     * Determine if proxies should be generated on-the-fly at runtime.
     * * For production environments, this should be set to 'false' via config 
     * to ensure optimal performance and security (Read-only filesystem support).
     *
     * @return bool
     */
    public static function isAutoGenerateEnabled(): bool
    {
        return (bool) config('spray-aop.auto_generate', true);
    }

    /**
     * Resolve the absolute filesystem path for a specific code generation stub.
     *
     * @param string $stubName The filename of the stub (without the .stub extension).
     * @return string Full path to the requested stub file.
     * * @example AopConfig::getStubPath('proxy.class') returns "/.../src/Stubs/proxy.class.stub"
     */
    public static function getStubPath(string $stubName): string
    {
        return self::STUB_PATH . "{$stubName}.stub";
    }
}
