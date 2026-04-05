<?php

namespace Spray\Aop\Console\Commands;

use Illuminate\Console\Command;

/**
 * Class RebuildProxiesCommand
 *
 * This command serves as a high-level utility to refresh the AOP environment.
 * It orchestrates the process of flushing the proxy cache and re-scanning
 * the application to ensure all proxies are up-to-date with the latest code.
 *
 * @package Spray\Aop\Commands
 */
class RebuildProxiesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'spray:aop-rebuild';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clear existing proxies and re-generate them immediately';

    /**
     * Execute the console command.
     *
     * This method sequentially calls 'spray:aop-clear' and 'spray:aop-cache'.
     * It is designed to be the primary command used during deployment pipelines.
     *
     * @return int Returns 0 on success, or an error code otherwise.
     */
    public function handle(): int
    {
        $this->info('Starting AOP Proxy Rebuild process...');

        // Step 1: Wipe the storage directory to avoid stale class definitions.
        $this->comment('Step 1: Clearing old proxies...');
        $this->call('spray:aop-clear');

        // Step 2: Scan and generate fresh proxies based on current attributes.
        $this->comment('Step 2: Generating fresh proxies...');
        $this->call('spray:aop-cache');

        $this->info('AOP Proxy Rebuild completed successfully!');

        return 0;
    }
}
