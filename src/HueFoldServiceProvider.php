<?php

namespace HueFold\Laravel;

use HueFold\Laravel\Http\WebhookController;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class HueFoldServiceProvider extends ServiceProvider
{
    public const VERSION = '0.3.0';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/huefold.php', 'huefold');
        $this->app->singleton(Client::class);
        $this->app->singleton(Connect::class);
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/huefold.php' => config_path('huefold.php')], 'huefold-config');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'huefold');
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'huefold');
        $this->publishes([Editor::directory() => public_path('vendor/huefold-editor')], 'huefold-editor');

        // The document editor's script and stylesheet for <x-huefold::editor> (cached for a year; the URL carries ?v=).
        Route::get('huefold/editor/{file}', fn (string $file) => Editor::response($file))
            ->where('file', 'huefold-editor\\.(js|css)')
            ->name('huefold.editor.asset');

        // No session, cookies or CSRF: HueFold signs every delivery instead.
        Route::post((string) config('huefold.webhook_path', 'huefold/webhooks'), WebhookController::class)
            ->middleware('throttle:120,1')
            ->name('huefold.webhooks');

        // Proves to HueFold that this site is yours (Settings → Developers → Sites → Verify).
        Route::get('.well-known/huefold.txt', function () {
            $line = (string) config('huefold.site_verification');
            abort_if($line === '', 404);

            return response($line."\n", 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
        })->name('huefold.verification');

        if ($this->app->runningInConsole()) {
            $this->commands([Console\CheckCommand::class]);
        }
    }
}
