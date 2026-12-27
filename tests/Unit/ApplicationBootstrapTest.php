<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class ApplicationBootstrapTest extends TestCase
{
    public function test_application_can_boot_before_environment_and_key_are_created(): void
    {
        $missingDirectory = sys_get_temp_dir().'/mutqin-bootstrap-'.bin2hex(random_bytes(8));
        $process = new Process([
            PHP_BINARY,
            '-r',
            <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->useEnvironmentPath(getenv('MUTQIN_TEST_ENV_DIRECTORY'));
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            echo 'Application booted without an environment file or app key.';
            PHP,
        ], dirname(__DIR__, 2), [
            'MUTQIN_TEST_ENV_DIRECTORY' => $missingDirectory,
            'APP_ENV' => 'testing',
            'APP_KEY' => '',
            'APP_CONFIG_CACHE' => $missingDirectory.'/config.php',
            'APP_ROUTES_CACHE' => $missingDirectory.'/routes.php',
            'SESSION_ENCRYPT' => 'true',
        ]);

        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
        $this->assertStringContainsString('Application booted', $process->getOutput());
    }
}
