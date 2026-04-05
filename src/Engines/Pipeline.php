<?php

namespace Spray\Aop\Engines;

use Closure;

/**
 * Class Pipeline
 *
 * This class coordinates the execution of multiple aspects around a single 
 * method invocation using a functional onion-style pipeline.
 *
 * @package Spray\Aop\Engines
 */
class Pipeline
{
    /**
     * @var array<\Spray\Aop\Contracts\Aspect> The list of aspect instances to pass through.
     */
    protected array $aspects = [];

    /**
     * @var array Metadata about the current execution context.
     */
    protected array $invocation = [];

    /**
     * Set the invocation context.
     *
     * @param array $invocation Must contain:
     * - 'instance': The object instance being intercepted.
     * - 'method':   The name of the intercepted method.
     * - 'args':     The arguments passed to the method.
     * - 'options':  Configuration options from the attribute.
     * @return $this
     */
    public function send(array $invocation): self
    {
        $this->invocation = $invocation;
        return $this;
    }

    /**
     * Set the aspects that the invocation should pass through.
     *
     * @param array<\Spray\Aop\Contracts\Aspect> $aspects
     * @return $this
     */
    public function through(array $aspects): self
    {
        $this->aspects = $aspects;
        return $this;
    }

    /**
     * Run the pipeline and return the result.
     *
     * @param Closure $destination The final core logic (the original method call).
     * @return mixed
     */
    public function then(Closure $destination): mixed
    {
        $pipeline = array_reduce(
            array_reverse($this->aspects),
            $this->carry(),
            $destination
        );

        return $pipeline($this->invocation);
    }

    /**
     * Get a closure that wraps an aspect around the next step in the stack.
     *
     * @return Closure
     */
    protected function carry(): Closure
    {
        return function ($nextAspect, $aspectInstance) {
            return function ($invocation) use ($nextAspect, $aspectInstance) {
                return $aspectInstance->handle($invocation, $nextAspect);
            };
        };
    }
}
