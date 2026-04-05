<?php

namespace Spray\Aop\Aspects;

use Spray\Aop\Contracts\Aspect;
use Closure;
use Throwable;

/**
 * Class BaseAspect
 *
 * An abstract helper class that provides a structured lifecycle for aspects.
 * Instead of overriding the handle method, you can simply implement before(), 
 * after(), or onException() hooks.
 *
 * @package Spray\Aop\Aspects
 */
abstract class BaseAspect implements Aspect
{
    /**
     * @param array $options Configuration options passed from the attribute.
     */
    public function __construct(
        protected array $options = []
    ) {}

    /**
     * The main entry point for the aspect. Coordinates the lifecycle hooks.
     *
     * @param array   $invocation An array containing metadata about the current execution:
     * - 'instance': The object instance being intercepted.
     * - 'method':   The name of the method being called.
     * - 'args':     The arguments passed to the method.
     * - 'options':  The options defined in the attribute.
     * @param Closure $next       The next link in the execution chain.
     * @return mixed
     * @throws Throwable
     */
    public function handle(array $invocation, Closure $next): mixed
    {
        $this->before($invocation);

        try {
            $result = $next($invocation);
            return $this->after($invocation, $result);
        } catch (Throwable $e) {
            return $this->onException($invocation, $e);
        }
    }

    /**
     * Logic to execute BEFORE the original method.
     *
     * @param array   $invocation An array containing metadata about the current execution:
     * - 'instance': The object instance being intercepted.
     * - 'method':   The name of the method being called.
     * - 'args':     The arguments passed to the method.
     * - 'options':  The options defined in the attribute.
     */
    protected function before(array $invocation): void {}

    /**
     * Logic to execute AFTER the original method successfully returns.
     *
     * @param array   $invocation An array containing metadata about the current execution:
     * - 'instance': The object instance being intercepted.
     * - 'method':   The name of the method being called.
     * - 'args':     The arguments passed to the method.
     * - 'options':  The options defined in the attribute.
     * @param mixed $result The result from the method execution.
     * @return mixed The (possibly modified) result.
     */
    protected function after(array $invocation, mixed $result): mixed
    {
        return $result;
    }

    /**
     * Logic to execute if the method execution throws an exception.
     *
     * @param array   $invocation An array containing metadata about the current execution:
     * - 'instance': The object instance being intercepted.
     * - 'method':   The name of the method being called.
     * - 'args':     The arguments passed to the method.
     * - 'options':  The options defined in the attribute.
     * @param Throwable $e
     * @return mixed
     * @throws Throwable
     */
    protected function onException(array $invocation, Throwable $e): mixed
    {
        throw $e;
    }
}
