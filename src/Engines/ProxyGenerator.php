<?php

namespace Spray\Aop\Engines;

use ReflectionClass;
use ReflectionMethod;
use ReflectionAttribute;
use Illuminate\Support\Facades\File;
use Spray\Aop\Attributes\AspectAttribute;
use Spray\Aop\Support\AopConfig;

/**
 * Class ProxyGenerator
 *
 * The orchestrator of the AOP proxy lifecycle. This engine bridges the gap between 
 * static code analysis and dynamic class generation. It coordinates scanning, 
 * stub compilation, and filesystem persistence.
 *
 * @package Spray\Aop\Engines
 */
class ProxyGenerator
{
    /** @var AopScanner */
    protected AopScanner $scanner;

    /** @var StubCompiler */
    protected StubCompiler $compiler;

    /**
     * ProxyGenerator constructor.
     *
     * @param AopScanner $scanner Service to inspect classes and methods.
     * @param StubCompiler $compiler Service to generate PHP code from templates.
     */
    public function __construct(AopScanner $scanner, StubCompiler $compiler)
    {
        $this->scanner = $scanner;
        $this->compiler = $compiler;
        $this->ensureDirectoryExists();
    }

    /**
     * Generate or load a proxy for the given class.
     *
     * This method acts as the gatekeeper for proxy lifecycle management. It follows 
     * a tiered logic to ensure optimal performance:
     * 1. **Cache First**: If a proxy already exists on disk, it's loaded and returned immediately.
     * 2. **Environment Protection**: If auto-generation is disabled (Production-ready mode), 
     * it gracefully fails over to the original class unless a 'force' flag is provided.
     * 3. **Just-In-Time Generation**: Compiles the stub, persists it to the filesystem, 
     * and registers it into the current request's memory.
     *
     * @param string $originalClass The fully qualified name of the target class.
     * @param bool $force If true, ignores the 'auto_generate' config (used by CLI commands).
     * @return array{proxy: string, skipped: bool} Metadata containing the proxy's FQN and its generation status.
     * @throws \ReflectionException If the original class is not resolvable.
     */
    public function generate(string $originalClass, bool $force = false): array
    {
        $reflection = new ReflectionClass($originalClass);
        $proxyClassName = $this->getProxyClassName($reflection);
        $fullProxyClassName = AopConfig::PROXY_NAMESPACE . "\\" . $proxyClassName;
        $filePath = AopConfig::getProxyPath() . '/' . $proxyClassName . '.php';

        /**
         * Tier 1: Fast-path. 
         * The proxy is already warmed up. We only need to ensure it's loaded.
         */
        if (File::exists($filePath)) {
            require_once $filePath;
            return [
                'proxy' => $fullProxyClassName,
                'skipped' => true
            ];
        }

        /**
         * Tier 2: Safety-path.
         * If the developer has disabled on-the-fly generation, we bypass it.
         * This prevents I/O overhead and permission errors in immutable environments.
         * The '$force' flag allows Artisan commands to bypass this restriction.
         */
        if (!AopConfig::isAutoGenerateEnabled() && !$force) {
            return [
                'proxy' => $originalClass,
                'skipped' => true
            ];
        }


        /**
         * Tier 3: Generation-path.
         * We delegate the code-building to the StubCompiler and persist the result.
         */
        $code = $this->compiler->compile('proxy.class', [
            'namespace'          => AopConfig::PROXY_NAMESPACE,
            'pipeline_namespace' => Pipeline::class, // Central pipeline for aspect execution.
            'proxyClassName'     => $proxyClassName,
            'originalClass'      => $reflection->getName(),
            'implements'         => $this->getImplementsString($reflection),
            'methodsCode'        => $this->generateMethodsCode($reflection),
        ]);

        File::put($filePath, $code);
        require_once $filePath;

        return [
            'proxy' => $fullProxyClassName,
            'skipped' => false
        ];
    }

    /**
     * Traverse a directory and generate proxies for all eligible classes.
     * Usually triggered via Artisan commands for production warming.
     *
     * @param string $directory Path to scan (e.g., app_path()).
     * @param \Closure|null $onEach Callback for progress reporting: fn($class, $skipped).
     * @return int Total number of NEW proxies generated.
     */
    public function generateAll(string $directory, ?\Closure $onEach = null): int
    {
        $files = File::allFiles($directory);
        $count = 0;

        foreach ($files as $file) {
            $class = $this->scanner->getClassNamespaceFromFile($file->getRealPath());

            if ($class && class_exists($class) && !$this->scanner->isInternal($class)) {
                if ($this->scanner->hasAspects($class)) {
                    $result = $this->generate($class, true);

                    if ($onEach) {
                        $onEach($class, $result['skipped']);
                    }

                    if (!$result['skipped']) {
                        $count++;
                    }
                }
            }
        }

        return $count;
    }

    /**
     * Purge all generated proxy files from the configured storage directory.
     *
     * @return bool True if directory was cleaned, false if it didn't exist.
     */
    public function clearAll(): bool
    {
        $path = AopConfig::getProxyPath();

        if (File::exists($path)) {
            return File::cleanDirectory($path);
        }

        return false;
    }

    /**
     * Iterate through class methods and generate interception code for those with Aspects.
     *
     * @param ReflectionClass $reflection
     * @return string Compiled PHP code for all proxied methods.
     */
    protected function generateMethodsCode(\ReflectionClass $reflection): string
    {
        $methodsCode = "";
        foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if ($this->scanner->shouldIntercept($method) && !$method->isFinal() && !$method->isStatic()) {
                $aspectsData = $this->buildAspectsData($method);

                if ($aspectsData['has_aspects']) {
                    $methodsCode .= $this->compiler->compile('proxy.method', [
                        'methodSignature' => $this->getMethodSignature($method),
                        'methodName'      => $method->getName(),
                        'aspects_list'    => $aspectsData['aspects_list'],
                        'all_options'     => $aspectsData['all_options'],
                    ]);
                }
            }
        }
        return $methodsCode;
    }

    /**
     * Generates a valid PHP method signature including parameters, default values, and return types.
     * * This method mirrors the original method's signature to ensure full inheritance 
     * compatibility in the generated proxy class.
     *
     * @param \ReflectionMethod $method The reflection of the target method.
     * @return string The complete method signature string (e.g., "public function name($arg = 1): string").
     */
    protected function getMethodSignature(\ReflectionMethod $method): string
    {
        $params = [];

        foreach ($method->getParameters() as $param) {
            $type = '';
            if ($param->hasType()) {
                $type = $this->resolveType($param->getType()) . ' ';
            }

            $name = '$' . $param->getName();
            $variadic = $param->isVariadic() ? '...' : '';

            $default = '';
            if ($param->isDefaultValueAvailable()) {
                $defaultValue = $param->getDefaultValue();
                $default = ' = ' . var_export($defaultValue, true);
            }

            $params[] = "{$type}{$variadic}{$name}{$default}";
        }

        $returnType = '';
        if ($method->hasReturnType()) {
            $returnType = ': ' . $this->resolveType($method->getReturnType());
        }

        return "public function {$method->getName()}(" . implode(', ', $params) . "){$returnType}";
    }

    /**
     * Resolves reflection types into a string representation compatible with generated code.
     * * It handles:
     * - Named types (string, int, bool, mixed, self, static).
     * - Fully Qualified Class Names (FQCN) by prepending a backslash to non-built-in classes.
     * - Union Types (TypeA|TypeB) introduced in PHP 8.0.
     * - Intersection Types (TypeA&TypeB) introduced in PHP 8.1.
     *
     * @param \ReflectionType|null $type The reflection type object to resolve.
     * @return string The resolved type hint string.
     */
    private function resolveType(?\ReflectionType $type): string
    {
        if (!$type) {
            return '';
        }

        if ($type instanceof \ReflectionNamedType) {
            $name = $type->getName();
            return ($type->isBuiltin() || $name === 'mixed' || $name === 'self' || $name === 'static')
                ? $name
                : '\\' . $name;
        }

        if ($type instanceof \ReflectionUnionType || $type instanceof \ReflectionIntersectionType) {
            $types = array_map(function (\ReflectionNamedType $t) {
                $name = $t->getName();
                return ($t->isBuiltin() || $name === 'mixed' || $name === 'self' || $name === 'static')
                    ? $name
                    : '\\' . $name;
            }, $type->getTypes());

            $separator = ($type instanceof \ReflectionUnionType) ? '|' : '&';
            return implode($separator, $types);
        }

        return (string) $type;
    }

    /**
     * Collect and merge Aspect attributes from both the Class and Method levels.
     *
     * @param ReflectionMethod $method
     * @return array{has_aspects: bool, aspects_list?: string, all_options?: string}
     */
    protected function buildAspectsData(\ReflectionMethod $method): array
    {
        $classReflection = $method->getDeclaringClass();

        // Merge attributes to support Class-wide and Method-specific aspects.
        $allAttributes = array_merge(
            $classReflection->getAttributes(AspectAttribute::class, ReflectionAttribute::IS_INSTANCEOF),
            $method->getAttributes(AspectAttribute::class, ReflectionAttribute::IS_INSTANCEOF)
        );

        if (empty($allAttributes)) {
            return ['has_aspects' => false];
        }

        $aspects = [];
        $allOptions = [];

        foreach ($allAttributes as $attr) {
            $instance = $attr->newInstance();
            $optionsStr = $this->compiler->formatArray($instance->options);

            $allOptions[$instance->aspectClass] = $instance->options;
            $aspects[] = "app('{$instance->aspectClass}', ['options' => {$optionsStr}])";
        }

        return [
            'has_aspects'  => true,
            'aspects_list' => implode(', ', $aspects),
            'all_options'  => $this->compiler->formatArray($allOptions)
        ];
    }

    /**
     * Generate a unique, deterministic proxy class name based on the original class.
     */
    private function getProxyClassName(ReflectionClass $reflection): string
    {
        return $reflection->getShortName() . 'Proxy_' . md5($reflection->getName());
    }

    /**
     * Resolve the list of interfaces the original class implements to maintain type safety.
     */
    private function getImplementsString(ReflectionClass $reflection): string
    {
        $interfaces = $reflection->getInterfaceNames();
        return !empty($interfaces) ? 'implements \\' . implode(', \\', $interfaces) : '';
    }

    /**
     * Ensure the storage directory exists and is writable.
     */
    private function ensureDirectoryExists(): void
    {
        $path = AopConfig::getProxyPath();
        if (!File::exists($path)) {
            File::makeDirectory($path, 0755, true);
        }
    }
}
