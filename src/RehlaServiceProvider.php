<?php

declare(strict_types=1);

namespace Rehla;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Rehla\Automation\FollowUpSender;
use Rehla\Automation\ProviderManager;
use Rehla\Console\AutomateCommand;
use Rehla\Console\InstallCommand;
use Rehla\Console\PruneCommand;
use Rehla\Console\ReportCommand;
use Rehla\Http\Middleware\AuthorizePanel;
use Rehla\Http\Middleware\RecordActivity;
use Rehla\Services\ConsentManager;
use Rehla\Services\JourneyRegistry;
use Rehla\Services\ProgressQuery;
use Rehla\Services\ProgressTracker;
use Rehla\Services\TemplateSuggester;

final class RehlaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/rehla.php', 'rehla');

        $this->app->singleton(RehlaManager::class, static fn (Application $app): RehlaManager => new RehlaManager($app));
        $this->app->alias(RehlaManager::class, 'rehla');

        $this->app->singleton(JourneyRegistry::class, static fn (Application $app): JourneyRegistry => new JourneyRegistry(
            (array) $app->make(Config::class)->get('rehla.journeys', []),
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
                __DIR__.'/../config/rehla.php' => $this->app->configPath('rehla.php'),
            ], 'rehla-config');

            $this->publishes([
                __DIR__.'/../database/migrations' => $this->app->databasePath('migrations'),
            ], 'rehla-migrations');

            $this->publishes([
                __DIR__.'/../resources/views' => $this->app->resourcePath('views/vendor/rehla'),
            ], 'rehla-views');

            $this->publishes([
                __DIR__.'/../resources/lang' => $this->app->langPath('vendor/rehla'),
            ], 'rehla-translations');
        }

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'rehla');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'rehla');

        $this->app->make(Router::class)->aliasMiddleware('rehla.activity', RecordActivity::class);

        $this->registerPanelRoutes();
        $this->registerWebhookRoutes();
    }

    private function registerWebhookRoutes(): void
    {
        $config = $this->app->make(Config::class);

        if ((string) $config->get('rehla.automation.providers.meta.verify_token', '') === ''
            || (string) $config->get('rehla.automation.providers.meta.app_secret', '') === '') {
            return;
        }

        Route::group([
            'prefix' => (string) $config->get('rehla.webhooks.path', 'rehla/webhooks/meta'),
            'middleware' => (array) $config->get('rehla.webhooks.middleware', ['api']),
        ], function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/webhooks.php');
        });
    }

    private function registerPanelRoutes(): void
    {
        if (! (bool) $this->app->make(Config::class)->get('rehla.panel.enabled', true)) {
            return;
        }

        $middleware = (array) $this->app->make(Config::class)->get('rehla.panel.middleware', ['web']);
        $middleware[] = AuthorizePanel::class;

        Route::group([
            'prefix' => (string) $this->app->make(Config::class)->get('rehla.panel.path', 'rehla'),
            'middleware' => $middleware,
            'as' => 'rehla.',
        ], function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });
    }
}
