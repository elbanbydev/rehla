<?php

declare(strict_types=1);

namespace Rihla;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Rihla\Console\ReportCommand;
use Rihla\Http\Middleware\AuthorizePanel;
use Rihla\Http\Middleware\RecordActivity;
use Rihla\Services\JourneyRegistry;
use Rihla\Services\ProgressQuery;
use Rihla\Services\ProgressTracker;
use Rihla\Services\TemplateSuggester;

final class RihlaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/rihla.php', 'rihla');

        $this->app->singleton(RihlaManager::class, static fn (Application $app): RihlaManager => new RihlaManager($app));
        $this->app->alias(RihlaManager::class, 'rihla');

        $this->app->singleton(JourneyRegistry::class, static fn (Application $app): JourneyRegistry => new JourneyRegistry(
            (array) $app->make(Config::class)->get('rihla.journeys', []),
        ));

        $this->app->singleton(ProgressTracker::class, static fn (Application $app): ProgressTracker => new ProgressTracker(
            $app->make(JourneyRegistry::class),
            $app->make(Dispatcher::class),
        ));

        $this->app->singleton(ProgressQuery::class, static fn (Application $app): ProgressQuery => new ProgressQuery(
            $app->make(JourneyRegistry::class),
        ));

        $this->app->singleton(TemplateSuggester::class, static fn (): TemplateSuggester => new TemplateSuggester);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ReportCommand::class]);

            $this->publishes([
                __DIR__.'/../config/rihla.php' => $this->app->configPath('rihla.php'),
            ], 'rihla-config');

            $this->publishes([
                __DIR__.'/../database/migrations' => $this->app->databasePath('migrations'),
            ], 'rihla-migrations');

            $this->publishes([
                __DIR__.'/../resources/views' => $this->app->resourcePath('views/vendor/rihla'),
            ], 'rihla-views');

            $this->publishes([
                __DIR__.'/../resources/lang' => $this->app->langPath('vendor/rihla'),
            ], 'rihla-translations');
        }

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'rihla');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'rihla');

        $this->app->make(Router::class)->aliasMiddleware('rihla.activity', RecordActivity::class);

        $this->registerPanelRoutes();
    }

    private function registerPanelRoutes(): void
    {
        if (! (bool) $this->app->make(Config::class)->get('rihla.panel.enabled', true)) {
            return;
        }

        $middleware = (array) $this->app->make(Config::class)->get('rihla.panel.middleware', ['web']);
        $middleware[] = AuthorizePanel::class;

        Route::group([
            'prefix' => (string) $this->app->make(Config::class)->get('rihla.panel.path', 'rihla'),
            'middleware' => $middleware,
            'as' => 'rihla.',
        ], function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });
    }
}
