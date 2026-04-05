<?php

namespace Spray\Aop\Console\Commands;

use Illuminate\Console\Command;
use Spray\Aop\Engines\ProxyGenerator;

/**
 * Class ClearProxiesCommand
 *
 * This command provides a safe mechanism to purge all generated proxy classes
 * from the AOP storage directory. 
 * * Use Cases:
 * - During development when Aspect logic or Attributes are modified.
 * - As part of a CI/CD pipeline to ensure a fresh build.
 * - Troubleshooting unexpected proxy behavior.
 *
 * @package Spray\Aop\Commands
 */
class ClearProxiesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'spray:aop-clear';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Purge all generated AOP proxy classes from storage';

    /**
     * Execute the console command.
     *
     * This method interacts with the ProxyGenerator engine to perform the cleanup.
     * It uses a non-destructive approach (cleanDirectory) to preserve the directory 
     * structure while removing its content.
     *
     * @param ProxyGenerator $generator The core AOP engine handling the lifecycle of proxies.
     * @return int Exit code (0 for success)
     */
    public function handle(ProxyGenerator $generator): int
    {
        // Delegation to the generator ensures that the logic for "what constitutes a proxy"
        // and "where they live" remains centralized within the engine.
        if ($generator->clearAll()) {
            $this->info('AOP Proxies directory has been cleared successfully.');
        } else {
            $this->comment('Proxy directory is already empty or does not exist.');
        }

        return 0; // Command::SUCCESS
    }
}
