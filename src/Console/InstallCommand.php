<?php

declare(strict_types=1);

namespace Rehla\Console;

use Illuminate\Console\Command;

final class InstallCommand extends Command
{
    /** @var string */
    protected $signature = 'rehla:install {--force : Run the migrations in production without asking}';

    /** @var string */
    protected $description = 'Publish the Rehla config (if missing) and create its tables. Safe to run again.';

    public function handle(): int
    {
        if (! file_exists($this->laravel->configPath('rehla.php'))) {
            $this->callSilently('vendor:publish', ['--tag' => 'rehla-config']);
            $this->info('Published config/rehla.php');
        }

        $path = realpath(__DIR__.'/../../database/migrations');

        if ($path === false) {
            $this->error('Rehla migrations directory not found.');

            return self::FAILURE;
        }

        return $this->call('migrate', [
            '--path' => $path,
            '--realpath' => true,
            '--force' => (bool) $this->option('force'),
        ]);
    }
}
