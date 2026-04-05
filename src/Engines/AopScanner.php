<?php

namespace Spray\Aop\Engines;

use ReflectionClass;
use ReflectionMethod;
use ReflectionAttribute;
use Spray\Aop\Attributes\AspectAttribute;
use Spray\Aop\Support\AopConfig;

/**
 * Class AopScanner
 *
 * This service provides centralized inspection logic for the AOP engine. 
 * It is responsible for identifying target classes/methods, filtering internal 
 * framework classes, and resolving class namespacing from the filesystem.
 *
 * @package Spray\Aop\Engines
 */
class AopScanner
{
    /**
     * Check if a class or any of its public methods are decorated with AOP attributes.
     *
     * @param ReflectionClass|string $reflection The class to scan.
     * @return bool True if at least one aspect attribute is found.
     */
    public function hasAspects(ReflectionClass|string $reflection): bool
    {
        $reflection = $reflection instanceof ReflectionClass
            ? $reflection
            : new ReflectionClass($reflection);

        // 1. Check Class-level Attributes
        if (!empty($reflection->getAttributes(AspectAttribute::class, ReflectionAttribute::IS_INSTANCEOF))) {
            return true;
        }

        // 2. Check Method-level Attributes
        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($this->shouldIntercept($method)) {
                if (!empty($method->getAttributes(AspectAttribute::class, ReflectionAttribute::IS_INSTANCEOF))) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Determine if a method is eligible for interception.
     * Currently, only public, non-static, non-final, and non-constructor methods can be proxied.
     *
     * @param ReflectionMethod $method
     * @return bool
     */
    public function shouldIntercept(ReflectionMethod $method): bool
    {
        return $method->isPublic() &&
            !$method->isConstructor() &&
            !$method->isFinal() &&
            !$method->isStatic();
    }

    /**
     * Determine if a class or service belongs to the internal infrastructure.
     *
     * This guard is critical for preventing infinite recursion and bootstrap loops. 
     * It filters out:
     * 1. Core Laravel Service Aliases (e.g., 'config', 'app') that are resolved during early bootstrap.
     * 2. The Illuminate Namespace to prevent proxying Laravel core framework classes.
     * 3. The Spray AOP Namespace to ensure the engine doesn't attempt to proxy itself.
     * 4. Already generated Proxy classes to avoid redundant or nested proxying.
     *
     * @param string $class The fully qualified class name or Laravel service alias.
     * @return bool True if the class should be ignored by the AOP engine.
     */
    public function isInternal(string $class): bool
    {
        /**
         * Low-level Laravel services that must remain untouched. 
         * Intercepting these often leads to Circular Dependency exceptions during 
         * the Container's early resolution phase.
         */
        $laravelServices = [
            'app',
            'config',
            'log',
            'db',
            'files',
            'events',
            'router',
            'translator'
        ];

        return in_array($class, $laravelServices) ||
            str_starts_with($class, 'Illuminate\\') ||
            str_starts_with($class, AopConfig::BASE_NAMESPACE) ||
            str_contains($class, 'Proxy_');
    }

    /**
     * Extract the full namespaced class name from a physical PHP file.
     * Uses optimized regex to resolve namespace and class identifiers for cache generation.
     *
     * @param string $path Absolute path to the PHP file.
     * @return string|null Full class name (Namespace\Class) or null if not found.
     */
    public function getClassNamespaceFromFile(string $path): ?string
    {
        $content = file_get_contents($path);

        // Resolve Namespace
        if (!preg_match('/namespace\s+(.+?);/s', $content, $namespaceMatches)) {
            return null;
        }
        $namespace = trim($namespaceMatches[1]);

        // Resolve Class, Interface or Trait name
        if (!preg_match('/(?:class|interface|trait)\s+(\w+)/i', $content, $classMatches)) {
            return null;
        }
        $class = $classMatches[1];

        return $namespace . '\\' . $class;
    }

    /**
     * Verify if the given class resides within the configured scan paths.
     * * This check ensures the AOP engine only intercepts classes the developer 
     * explicitly intended to monitor. It uses Composer's ClassLoader to locate 
     * the file on disk without triggering PHP reflection, maximizing performance 
     * during the container's resolution phase.
     *
     * @param string $class The fully qualified class name.
     * @return bool True if the file is within a registered scan path.
     */
    public function isWithinScanPaths(string $class): bool
    {
        static $loader = null;
        $loader ??= require base_path('vendor/autoload.php');
        $filePath = $loader->findFile($class);

        if (!$filePath) {
            return false;
        }

        $realFilePath = realpath($filePath);

        foreach (AopConfig::getScanPaths() as $scanPath) {
            $absoluteScanPath = realpath($scanPath);

            if ($absoluteScanPath && str_starts_with($realFilePath, $absoluteScanPath)) {
                return true;
            }
        }

        return false;
    }
}
