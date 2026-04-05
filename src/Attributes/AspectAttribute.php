<?php

namespace Spray\Aop\Attributes;

/**
 * Class AspectAttribute
 *
 * This is the base structural class for all AOP-enabled attributes.
 *
 * IMPORTANT: When extending this class, you MUST apply the PHP #[\Attribute] 
 * marker to your child class. It is highly recommended to use the following flags:
 * `#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]`
 * * @example
 * ```php
 * #[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
 * class AuditLog extends AspectAttribute
 * {
 * public function __construct(string $action)
 * {
 * parent::__construct(AuditLogAspect::class, ['action' => $action]);
 * }
 * }
 * ```
 *
 * @package Spray\Aop\Attributes
 */
abstract class AspectAttribute
{
    /**
     * Create a new AspectAttribute instance.
     *
     * @param string $aspectClass The fully qualified class name (FQCN) of the aspect handler.
     * The handler class MUST implement {@see \Spray\Aop\Contracts\Aspect}.
     * For a structured lifecycle, you may extend {@see \Spray\Aop\Aspects\BaseAspect}.
     * * @param array  $options     Key-value pairs of configuration options to be passed 
     * to the aspect's handle method.
     */
    public function __construct(
        public string $aspectClass,
        public array $options = []
    ) {}
}
