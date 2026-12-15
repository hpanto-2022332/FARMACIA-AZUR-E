<?php

namespace App\Providers;

use App\Contracts\FelProviderInterface;
use App\Services\Fel\FakeFelProvider;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Vinculamos el proveedor FEL configurado en .env (por defecto Sandbox FakeFelProvider).
        $this->app->bind(FelProviderInterface::class, function () {
            return match (config('fel.provider')) {
                // Aquí se agregará el certificador contratado (ej. 'infile' => new InfileFelProvider())
                default => new FakeFelProvider(),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }
    }
}
