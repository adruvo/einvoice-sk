<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Laravel;

use Adruvo\EInvoice\Sapi\SapiClient;
use Adruvo\EInvoice\Sapi\StreamTransport;
use Adruvo\EInvoice\Sapi\Transport;
use Adruvo\EInvoice\Validation\SlovakValidator;
use Adruvo\EInvoice\Validation\Validator;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

final class EInvoiceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/einvoice.php', 'einvoice');
        $this->app->bind(Validator::class, SlovakValidator::class);
        $this->app->bind(Transport::class, static fn(): Transport => new StreamTransport());
        $this->app->singleton(SapiClient::class, static fn(Application $app): SapiClient => new SapiClient(
            (string) config('einvoice.sapi.url'),
            (string) config('einvoice.sapi.client_id'),
            (string) config('einvoice.sapi.client_secret'),
            $app->make(Transport::class),
            $app->make(Validator::class),
            $app->make(CacheTokenStore::class),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/einvoice.php' => config_path('einvoice.php')], 'einvoice-config');
            $this->commands([ValidateCommand::class]);
        }
    }
}
