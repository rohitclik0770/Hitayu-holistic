<?php

namespace Tests\Feature;

use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

class ArchitectureStandardsTest extends TestCase
{
    public function test_production_code_does_not_contain_debug_calls(): void
    {
        $this->assertNoPatternInPhpFiles('/\b(dd|dump|print_r|var_dump)\s*\(/', ['app', 'routes', 'database']);
    }

    public function test_controllers_do_not_use_inline_validation(): void
    {
        $this->assertNoPatternInPhpFiles('/->validate\s*\(/', ['app/Http/Controllers']);
    }

    public function test_file_length_limits_are_respected(): void
    {
        foreach ($this->phpFiles('app/Http/Controllers') as $file_path) {
            $this->assertLessThanOrEqual(300, count(file($file_path) ?: []), $file_path.' exceeds controller length limit.');
        }

        foreach ($this->phpFiles('app/Services') as $file_path) {
            $this->assertLessThanOrEqual(500, count(file($file_path) ?: []), $file_path.' exceeds service length limit.');
        }
    }

    public function test_method_length_limit_is_respected(): void
    {
        foreach ($this->phpFiles('app') as $file_path) {
            $class_name = $this->classNameFromFile($file_path);

            if (! $class_name || ! class_exists($class_name)) {
                continue;
            }

            $reflection = new ReflectionClass($class_name);

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC | ReflectionMethod::IS_PROTECTED | ReflectionMethod::IS_PRIVATE) as $method) {
                if ($method->getDeclaringClass()->getName() !== $class_name) {
                    continue;
                }

                $method_length = $method->getEndLine() - $method->getStartLine() + 1;

                $this->assertLessThanOrEqual(100, $method_length, $class_name.'::'.$method->getName().' exceeds method length limit.');
            }
        }
    }

    public function test_state_changing_routes_use_form_requests(): void
    {
        $controller_files = $this->phpFiles('app/Http/Controllers');

        foreach ($controller_files as $file_path) {
            $contents = file_get_contents($file_path) ?: '';

            if (! preg_match_all('/public function (store|update|destroy|authenticate|logout)\s*\(([^)]*)\)/', $contents, $matches, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($matches as $match) {
                $parameters = $match[2];

                if ($match[1] === 'logout') {
                    continue;
                }

                $this->assertMatchesRegularExpression('/\\\\?App\\\\Http\\\\Requests\\\\|[A-Z][A-Za-z]+Request\s+\$/', $parameters, $file_path.'::'.$match[1].' must use a Form Request.');
            }
        }
    }

    /**
     * @param  list<string>  $directories
     */
    private function assertNoPatternInPhpFiles(string $pattern, array $directories): void
    {
        foreach ($directories as $directory) {
            foreach ($this->phpFiles($directory) as $file_path) {
                $contents = file_get_contents($file_path) ?: '';

                $this->assertDoesNotMatchRegularExpression($pattern, $contents, 'Forbidden pattern found in '.$file_path);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function phpFiles(string $directory): array
    {
        $base_path = base_path($directory);

        if (! is_dir($base_path)) {
            return [];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base_path));

        foreach ($iterator as $file) {
            if (! $file instanceof \SplFileInfo) {
                continue;
            }

            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    private function classNameFromFile(string $file_path): ?string
    {
        $contents = file_get_contents($file_path) ?: '';

        if (! preg_match('/namespace\s+([^;]+);.*?class\s+([A-Za-z0-9_]+)/s', $contents, $matches)) {
            return null;
        }

        return $matches[1].'\\'.$matches[2];
    }
}
