<?php

declare(strict_types=1);

namespace Stepwise;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Stepwise\Automation\FollowUpSender;
use Stepwise\Automation\ProviderManager;
use Stepwise\Console\AutomateCommand;
use Stepwise\Console\InstallCommand;
use Stepwise\Console\PruneCommand;
use Stepwise\Console\ReportCommand;
use Stepwise\Http\Middleware\AuthorizePanel;
use Stepwise\Http\Middleware\RecordActivity;
use Stepwise\Services\ConsentManager;
use Stepwise\Services\JourneyRegistry;
use Stepwise\Services\ProgressQuery;
use Stepwise\Services\ProgressTracker;
use Stepwise\Services\TemplateSuggester;

final class StepwiseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/stepwise.php', 'stepwise');

        $this->app->singleton(StepwiseManager::class, static fn (Application $app): StepwiseManager => new StepwiseManager($app));
        $this->app->alias(StepwiseManager::class, 'stepwise');

        $this->app->singleton(JourneyRegistry::class, static fn (Application $app): JourneyRegistry => new JourneyRegistry(
            (array) $app->make(Config::class)->get('stepwise.journeys', []),
        ));

        $this->app->singleton(ProgressTracker::class, static fn (Application $app): ProgressTracker => new ProgressTracker(
            $app->make(JourneyRegistry::class),
            $app->make(Dispatcher::class),
        ));

        $this->app->singleton(ProgressQuery::class, static fn (Application $app): ProgressQuery => new ProgressQuery(
            $app->make(JourneyRegistry::class),
        ));

        $this->app->singleton(ProviderManager::class);
        $this->app->singleton(FollowUpSender::class);
        $this->app->singleton(ConsentManager::class);

        $this->app->singleton(TemplateSuggester::class, static fn (): TemplateSuggester => new TemplateSuggester);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([InstallCommand::class, ReportCommand::class, AutomateCommand::class, PruneCommand::class]);

            $this->publishes([
                __DIR__.'/../config/stepwise.php' => $this->app->configPath('stepwise.php'),
            ], 'stepwise-config');

            $this->publishes([
                __DIR__.'/../database/migrations' => $this->app->databasePath('migrations'),
            ], 'stepwise-migrations');

            $this->publishes([
                __DIR__.'/../resources/views' => $this->app->resourcePath('views/vendor/stepwise'),
            ], 'stepwise-views');

            $this->publishes([
                __DIR__.'/../resources/lang' => $this->app->langPath('vendor/stepwise'),
            ], 'stepwise-translations');
        }

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'stepwise');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'stepwise');

        $this->app->make(Router::class)->aliasMiddleware('stepwise.activity', RecordActivity::class);

        $this->registerPanelRoutes();
        $this->registerWebhookRoutes();
    }

    private function registerWebhookRoutes(): void
    {
        $config = $this->app->make(Config::class);

        if ((string) $config->get('stepwise.automation.providers.meta.verify_token', '') === ''
            || (string) $config->get('stepwise.automation.providers.meta.app_secret', '') === '') {
            return;
        }

        Route::group([
            'prefix' => (string) $config->get('stepwise.webhooks.path', 'stepwise/webhooks/meta'),
            'middleware' => (array) $config->get('stepwise.webhooks.middleware', ['api']),
        ], function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/webhooks.php');
        });
    }

    private function registerPanelRoutes(): void
    {
        if (! (bool) $this->app->make(Config::class)->get('stepwise.panel.enabled', true)) {
            return;
        }

        $middleware = (array) $this->app->make(Config::class)->get('stepwise.panel.middleware', ['web']);
        $middleware[] = AuthorizePanel::class;

        Route::group([
            'prefix' => (string) $this->app->make(Config::class)->get('stepwise.panel.path', 'stepwise'),
            'middleware' => $middleware,
            'as' => 'stepwise.',
        ], function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });
    }
}
