<?php

namespace Spray\Aop\Providers;

use Illuminate\Support\ServiceProvider;
use Spray\Aop\Engines\ProxyGenerator;
use Spray\Aop\Engines\AopScanner;
use Spray\Aop\Engines\StubCompiler;
use Spray\Aop\Support\AopConfig;

/**
 * Class AopServiceProvider
 *
 * The central service provider for the Spray AOP package.
 * This class is responsible for bootstrapping the AOP engine, registering 
 * core services into the Laravel container, and hooking into the resolution 
 * process to dynamically swap target classes with their generated proxies.
 *
 * @package Spray\Aop\Providers
 */
class AopServiceProvider extends ServiceProvider
{
    /**
     * Register the AOP core services and set up the interception hook.
     *
     * @return void
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/aop.php', 'spray-aop');

        // Registering core engine components as singletons for performance.
        $this->app->singleton(AopScanner::class, fn() => new AopScanner());
        $this->app->singleton(StubCompiler::class, fn() => new StubCompiler());

        $this->app->singleton(ProxyGenerator::class, function ($app) {
            return new ProxyGenerator(
                $app->make(AopScanner::class),
                $app->make(StubCompiler::class)
            );
        });

        /**
         * Hooking into Laravel's Container resolution.
         * 'beforeResolving' allows us to intercept a class request and bind our 
         * proxy logic BEFORE the actual instance is created.
         */
        $this->app->beforeResolving(function ($abstract, $parameters, $app) {
            $this->interceptAndProxy($abstract, $app);
        });
    }

    /**
     * Bootstrap the application services.
     * Registers console commands for proxy management when running in CLI mode.
     *
     * @return void
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/aop.php' => config_path('spray-aop.php'),
            ], 'spray-aop-config');

            $this->commands([
                \Spray\Aop\Console\Commands\ClearProxiesCommand::class,
                \Spray\Aop\Console\Commands\CacheProxiesCommand::class,
                \Spray\Aop\Console\Commands\RebuildProxiesCommand::class,
                \Spray\Aop\Console\Commands\MakeAspectCommand::class,
            ]);
        }
    }

    /**
     * Intercept the class resolution and swap it with a Proxy if necessary.
     *
     * This is the "Entry Point" for the AOP engine into the Laravel Container. 
     * It hook into the resolution process to check if a class is decorated with 
     * Aspects. If so, it dynamically swaps the binding to a generated Proxy.
     *
     * Key Responsibilities:
     * 1. **Bootstrap Protection**: Short-circuits for critical services (config, scanner) to avoid circular dependencies.
     * 2. **Path Filtering**: Ensures only classes within 'scan_paths' are analyzed, respecting developer boundaries.
     * 3. **Recursion Guard**: Uses a static registry to track and prevent infinite loops during deep dependency resolution.
     * 4. **Runtime Swapping**: Overrides the Container binding using a singleton closure that lazy-loads the Proxy.
     *
     * @param mixed $abstract The class name or alias being resolved.
     * @param \Illuminate\Contracts\Foundation\Application $app
     * @return void
     */
    protected function interceptAndProxy($abstract, $app): void
    {
        /**
         * Bootstrap Guard: 
         * Prevent the engine from intercepting its own dependencies or Laravel's core 
         * configuration during the initial container warmup phase.
         */
        if ($abstract === 'config' || $abstract === AopScanner::class) {
            return;
        }

        // Global Kill-switch & Basic Validation.
        if (!AopConfig::isEnabled() || !is_string($abstract) || !class_exists($abstract)) {
            return;
        }

        /**
         * Performance Optimization: 
         * Re-use the scanner instance across the entire request lifecycle.
         */
        static $scanner = null;
        $scanner ??= new AopScanner();

        /**
         * Domain Filtering:
         * Skip internal Laravel namespaces and classes outside the user-defined 'scan_paths'.
         * This keeps the engine's overhead minimal and predictable.
         */
        if ($scanner->isInternal($abstract) || !$scanner->isWithinScanPaths($abstract)) {
            return;
        }

        /**
         * Recursion Guard:
         * Prevents the container from re-triggering this hook while we are in the 
         * middle of resolving the same abstract.
         */
        static $processed = [];
        if (isset($processed[$abstract])) {
            return;
        }
        $processed[$abstract] = true;

        /**
         * Final Check:
         * Only if the class actually uses Aspect Attributes do we perform the swap.
         */
        if ($scanner->hasAspects($abstract)) {
            $app->singleton($abstract, function ($app) use ($abstract) {
                /** @var ProxyGenerator $generator */
                $generator = $app->make(ProxyGenerator::class);

                /**
                 * The generator handles the logic of checking the cache on disk
                 * or generating the proxy class just-in-time (JIT).
                 */
                $result = $generator->generate($abstract);

                // Return the instance of the Proxy class instead of the original one.
                return $app->make($result['proxy']);
            });
        }
    }
}
