<?php

namespace Spray\Aop\Console\Commands;

use Illuminate\Console\GeneratorCommand;
use Illuminate\Support\Str;
use Symfony\Component\Console\Input\InputOption;
use Spray\Aop\Engines\StubCompiler;

/**
 * Class MakeAspectCommand
 *
 * This command handles the generation of an Aspect class and its corresponding 
 * Attribute. It supports dynamic method stubbing (Before, After, Around, Exception)
 * and ensures modern PHP standards in the generated code.
 *
 * @package Spray\Aop\Console\Commands
 */
class MakeAspectCommand extends GeneratorCommand
{
    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'spray:make-aspect';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a new AOP Aspect and its associated Attribute';

    /**
     * The type of class being generated.
     *
     * @var string
     */
    protected $type = 'Aspect';

    /**
     * The Stub compiler instance.
     *
     * @var StubCompiler
     */
    protected $compiler;

    /**
     * Execute the console command.
     *
     * @return bool|null
     */
    public function handle()
    {
        $this->compiler = $this->laravel->make(StubCompiler::class);

        $originalInput = $this->getNameInput();
        $aspectName = $this->parseAspectName($originalInput);

        // Set the name argument to the qualified aspect name for GeneratorCommand
        $this->input->setArgument('name', $aspectName);

        if (parent::handle() === false && !$this->option('force')) {
            return false;
        }

        // Generate the matching Attribute
        $this->createAttribute($originalInput);

        // Reset the name argument for the final info message
        $this->input->setArgument('name', $originalInput);

        $this->info('AOP stack (Aspect & Attribute) generated successfully.');

        return true;
    }

    /**
     * Build the Aspect class with dynamic methods and imports.
     *
     * @param string $name
     * @return string
     */
    protected function buildClass($name)
    {
        $stub = $this->files->get($this->getStub());
        $methods = [];
        $imports = [];

        // Determine which hooks to implement
        if (!$this->hasMethodOptions()) {
            $methods[] = $this->getMethodStub('before');
            $methods[] = $this->getMethodStub('after');
        } else {
            // Respect the logical execution order in the class structure
            if ($this->option('around')) {
                $methods[] = $this->getMethodStub('around');
                $imports[] = "use Closure;";
            }

            if ($this->option('before'))    $methods[] = $this->getMethodStub('before');
            if ($this->option('after'))     $methods[] = $this->getMethodStub('after');

            if ($this->option('exception')) {
                $methods[] = $this->getMethodStub('exception');
                $imports[] = "use Throwable;";
            }
        }

        $importsCode = !empty($imports)
            ? "\n" . implode("\n", array_unique($imports)) . "\n"
            : "";

        return $this->compiler->render($stub, [
            'namespace' => $this->getNamespace($name),
            'imports'   => $importsCode,
            'class'     => class_basename($name),
            'methods'   => implode("\n\n", $methods),
            'date'      => now()->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Generate the Attribute class file.
     *
     * @param string $name
     * @return void
     */
    protected function createAttribute($name)
    {
        $fullAttributeName = $this->qualifyAttributeClass($name);

        if ($this->alreadyExists($fullAttributeName) && !$this->option('force')) {
            $this->error("Attribute [{$fullAttributeName}] already exists!");
            return;
        }

        $path = $this->getPath($fullAttributeName);
        $this->makeDirectory($path);

        $this->files->put($path, $this->buildAttributeClass($fullAttributeName));
    }

    /**
     * Build the Attribute class content.
     *
     * @param string $fullAttributeName
     * @return string
     */
    protected function buildAttributeClass($fullAttributeName)
    {
        $stub = $this->files->get(__DIR__ . '/../../Stubs/attribute.stub');
        $originalInput = $this->getNameInput();
        $aspectClass = $this->qualifyClass($this->parseAspectName($originalInput));

        return $this->compiler->render($stub, [
            'namespace'         => $this->getNamespace($fullAttributeName),
            'class'             => class_basename($fullAttributeName),
            'aspect_fqn'        => $aspectClass,
            'aspect_class'      => class_basename($aspectClass),
            'attribute_targets' => $this->buildAttributeTargets(),
            'date'              => now()->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Get the method snippet stub.
     *
     * @param string $type
     * @return string
     */
    protected function getMethodStub($type)
    {
        return $this->files->get(__DIR__ . "/../../Stubs/methods/{$type}.stub");
    }

    /**
     * Check if any method-specific options were provided.
     *
     * @return bool
     */
    protected function hasMethodOptions()
    {
        return $this->option('before') || $this->option('after') ||
            $this->option('exception') || $this->option('around');
    }

    /**
     * Parse and format the Aspect name, ensuring the 'Aspect' suffix.
     *
     * @param string $name
     * @return string
     */
    protected function parseAspectName($name)
    {
        $name = str_replace(['\\', '/'], '/', $name);
        $parts = explode('/', $name);
        $className = Str::studly(array_pop($parts));

        if (!Str::endsWith($className, 'Aspect')) {
            $className .= 'Aspect';
        }

        return (count($parts) > 0)
            ? implode('/', array_map(fn($p) => Str::studly($p), $parts)) . '/' . $className
            : $className;
    }

    /**
     * Construct the Attribute target bitmask string.
     *
     * @return string
     */
    protected function buildAttributeTargets()
    {
        $targets = [];
        if (!$this->option('class') && !$this->option('method')) {
            $targets = ['Attribute::TARGET_CLASS', 'Attribute::TARGET_METHOD'];
        } else {
            if ($this->option('class'))  $targets[] = 'Attribute::TARGET_CLASS';
            if ($this->option('method')) $targets[] = 'Attribute::TARGET_METHOD';
        }

        if ($this->option('repeatable')) {
            $targets[] = 'Attribute::IS_REPEATABLE';
        }

        return implode(' | ', $targets);
    }

    /**
     * Get the stub file for the generator.
     *
     * @return string
     */
    protected function getStub()
    {
        return __DIR__ . '/../../Stubs/aspect.base.stub';
    }

    /**
     * Get the default namespace for the class.
     *
     * @param string $rootNamespace
     * @return string
     */
    protected function getDefaultNamespace($rootNamespace)
    {
        return $rootNamespace . '\Aspects';
    }

    /**
     * Build the fully qualified Attribute class name.
     *
     * @param string $name
     * @return string
     */
    protected function qualifyAttributeClass($name)
    {
        $name = str_replace(['/', '\\'], '/', $name);
        $parts = explode('/', $name);
        $className = Str::studly(array_pop($parts));
        $path = implode('\\', array_map(fn($p) => Str::studly($p), $parts));

        $namespace = $this->laravel->getNamespace() . 'Attributes';

        return $path ? $namespace . '\\' . $path . '\\' . $className : $namespace . '\\' . $className;
    }

    /**
     * Get the console command options.
     *
     * @return array
     */
    protected function getOptions()
    {
        return [
            ['before', 'b', InputOption::VALUE_NONE, 'Include before() hook'],
            ['after', 'a', InputOption::VALUE_NONE, 'Include after() hook'],
            ['exception', 'e', InputOption::VALUE_NONE, 'Include onException() hook'],
            ['around', 'x', InputOption::VALUE_NONE, 'Include handle() (around) method'],
            ['class', 'c', InputOption::VALUE_NONE, 'Allow the attribute to be used on classes.'],
            ['method', 'm', InputOption::VALUE_NONE, 'Allow the attribute to be used on methods.'],
            ['repeatable', 'r', InputOption::VALUE_NONE, 'Make the attribute repeatable.'],
            ['force', null, InputOption::VALUE_NONE, 'Create the class even if it already exists'],
        ];
    }
}
