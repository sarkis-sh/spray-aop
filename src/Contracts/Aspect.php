<?php

namespace Spray\Aop\Contracts;

use Closure;

/**
 * Interface Aspect
 *
 * Defines the contract for all aspect handlers in the AOP system.
 *
 * @package Spray\Aop\Contracts
 */
interface Aspect
{
    /**
     * Handle the aspect logic.
     *
     * @param array   $invocation An array containing metadata about the current execution:
     * - 'instance': The object instance being intercepted.
     * - 'method':   The name of the method being called.
     * - 'args':     The arguments passed to the method.
     * - 'options':  The options defined in the attribute.
     * @param Closure $next       The next aspect in the pipeline or the original method call.
     *
     * @return mixed The result of the execution.
     */
    public function handle(array $invocation, Closure $next): mixed;
}
