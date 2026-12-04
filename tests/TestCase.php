<?php

declare(strict_types=1);

namespace Stepwise\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;
use Stepwise\StepwiseServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [StepwiseServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('auth.providers.users.model', Fixtures\User::class);
        $app['config']->set('stepwise.user_model', Fixtures\User::class);
        $app['config']->set('stepwise.journeys', [
            'default' => [
                'label' => 'Main journey',
                'steps' => [
                    'account' => 'Create the account',
                    'profile' => 'Complete the profile',
                    'first-order' => 'Place the first order',
                ],
            ],
            'sell' => [
                'label' => 'Seller journey',
                'steps' => [
                    'store' => 'Open a store',
                    'first-product' => 'Add the first product',
                ],
            ],
        ]);
        $app['config']->set('stepwise.panel.gate', 'viewStepwise');
        $app['config']->set('stepwise.automation.providers.meta.verify_token', 'vt');
        $app['config']->set('stepwise.automation.providers.meta.app_secret', 'shh');
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadLaravelMigrations();
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        Schema::table('users', static function (Blueprint $table): void {
            $table->string('phone')->nullable();
        });
    }

    /**
     * Define the panel gate and authenticate a user, mirroring a real app
     * where the ability requires a signed-in admin.
     */
    protected function allowPanel(): Fixtures\User
    {
        Gate::define('viewStepwise', static fn ($user = null): bool => $user !== null);

        $user = $this->makeUser();
        $this->actingAs($user);

        return $user;
    }

    protected function makeUser(array $attributes = []): Fixtures\User
    {
        static $counter = 0;
        $counter++;

        return Fixtures\User::query()->create(array_merge([
            'name' => 'User '.$counter,
            'email' => 'user'.$counter.'@example.com',
            'password' => 'password',
        ], $attributes));
    }
}
