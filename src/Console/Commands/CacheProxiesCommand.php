<?php

namespace Spray\Aop\Console\Commands;

use Illuminate\Console\Command;
use Spray\Aop\Engines\ProxyGenerator;
use Spray\Aop\Support\AopConfig;

/**
 * Class CacheProxiesCommand
 *
 * This command scans the application's source code to identify classes decorated with 
 * AOP attributes and pre-generates their corresponding proxy classes.
 * * Pre-generating proxies is highly recommended for production environments to eliminate
 * the overhead of runtime class generation and disk I/O during request processing.
 *
 * @package Spray\Aop\Commands
 */
class CacheProxiesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'spray:aop-cache';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Pre-generate all AOP proxy classes for production performance';

    /**
     * Execute the console command.
     *
     * This method orchestrates the pre-generation of AOP proxies by iterating through 
     * all directory paths defined in the package configuration ('scan_paths'). 
     * * It leverages the ProxyGenerator engine to perform deep scanning and code generation,
     * ensuring that all eligible classes are "warmed up" for production. 
     *
     * A closure is passed to the generator to provide real-time, granular CLI feedback,
     * maintaining a clean separation between the engine's core logic and the Console UI.
     *
     * @param ProxyGenerator $generator The core AOP engine responsible for scanning and generation.
     * @return int Exit code (0 for Success)
     */
    public function handle(ProxyGenerator $generator): int
    {
        $this->info('Scanning configured application paths for AOP attributes...');

        $total = 0;

        /**
         * We iterate through each path defined in the 'spray-aop.scan_paths' configuration.
         * This allows the package to support modular architectures, DDD, or standard Laravel structures.
         */
        foreach (AopConfig::getScanPaths() as $path) {
            // Ensure the path exists before attempting to scan to avoid filesystem exceptions.
            if (!is_dir($path)) {
                $this->warn("Skipping non-existent directory: {$path}");
                continue;
            }

            // The generateAll method returns the count of NEWLY generated proxies.
            $total += $generator->generateAll($path, function (string $class, bool $skipped) {
                if (!$skipped) {
                    $this->line("Generated proxy for: <info>{$class}</info>");
                } else {
                    // Use 'verbose' level or comment style for skipped files to keep the output clean.
                    $this->line("Skipped (cached): <comment>{$class}</comment>");
                }
            });
        }

        $this->info("Successfully cached {$total} new proxy classes.");

        return 0; // Command::SUCCESS
    }
}
