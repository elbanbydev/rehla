<?php

declare(strict_types=1);

namespace Stepwise\Console;

use Illuminate\Console\Command;

final class InstallCommand extends Command
{
    /** @var string */
    protected $signature = 'stepwise:install {--force : Run the migrations in production without asking}';

    /** @var string */
    protected $description = 'Publish the Stepwise config (if missing) and create its tables. Safe to run again.';

    public function handle(): int
    {
        if (! file_exists($this->laravel->configPath('stepwise.php'))) {
            $this->callSilently('vendor:publish', ['--tag' => 'stepwise-config']);
            $this->info('Published config/stepwise.php');
        }

        $path = realpath(__DIR__.'/../../database/migrations');

        if ($path === false) {
            $this->error('Stepwise migrations directory not found.');

            return self::FAILURE;
        }

        return $this->call('migrate', [
            '--path' => $path,
            '--realpath' => true,
            '--force' => (bool) $this->option('force'),
        ]);
    }
}
