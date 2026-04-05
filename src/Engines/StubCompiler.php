<?php

namespace Spray\Aop\Engines;

use Illuminate\Support\Facades\File;
use Spray\Aop\Support\AopConfig;
use Exception;

/**
 * Class StubCompiler
 *
 * This engine is responsible for generating PHP source code by compiling 
 * stub templates. It performs a simple placeholder replacement to maintain 
 * maximum performance and reliability without external dependencies.
 * * @package Spray\Aop\Engines
 */
class StubCompiler
{
    /**
     * Load, compile, and return the content of a specific stub file.
     *
     * @param string $stubName The name of the stub (e.g., 'proxy.class')
     * @param array $data An associative array of placeholders and their replacement values.
     * @return string The compiled source code.
     * * @throws Exception If the stub file does not exist in the configured paths.
     */
    public function compile(string $stubName, array $data): string
    {
        $stubPath = AopConfig::getStubPath($stubName);

        if (!File::exists($stubPath)) {
            throw new Exception("AOP Stub template not found at: {$stubPath}");
        }

        return $this->render(File::get($stubPath), $data);
    }

    /**
     * Replace placeholders within the stub content.
     * * Supports both formats: {{ variable }} and {{variable}}.
     * Note: This method performs a raw string replacement without automatic 
     * code formatting to ensure the generated output is exactly as provided.
     *
     * @param string $contents The raw content of the stub file.
     * @param array $data The data to inject into the placeholders.
     * @return string The processed content with trailing whitespaces removed.
     */
    public function render(string $contents, array $data): string
    {
        foreach ($data as $key => $value) {
            $placeholder = '{{ ' . $key . ' }}';
            $placeholderNoSpace = '{{' . $key . '}}';

            // Ensure the value is cast to string for replacement
            $contents = str_replace(
                [$placeholder, $placeholderNoSpace],
                (string) $value,
                $contents
            );
        }

        /**
         * Final Polish: 
         * Remove trailing horizontal whitespaces (spaces/tabs) at the end of 
         * each line to keep the file clean for PSR standards.
         */
        return preg_replace('/\h+$/m', '', $contents);
    }

    /**
     * Converts a PHP array into a clean, short-syntax string representation.
     * * This method is essential for source code generation. It transforms 
     * standard 'var_export' output (which uses old 'array()' syntax and 
     * numeric keys) into modern PHP '[]' syntax. This ensures the generated 
     * Proxy code is both PSR-compliant and syntactically correct.
     *
     * @param array $data The configuration or options array to format.
     * @return string A string representing the array in short [] syntax.
     */
    public function formatArray(array $data): string
    {
        // 1. Get the raw PHP representation of the array
        $export = var_export($data, true);

        // 2. Cleanup using Regex:
        // - Replace 'array(' with '['
        // - Replace closing ')' with ']'
        // - Remove numeric keys like '0 => ' to keep the array clean
        return preg_replace(
            ['/array\s*\(/', '/\)/', '/^\s*\d+\s+=>\s+/m'],
            ['[', ']', ''],
            $export
        );
    }
}
