<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Laravel\Tests;

use Adruvo\EInvoice\EInvoice;
use Adruvo\EInvoice\Laravel\EInvoiceServiceProvider;
use Adruvo\EInvoice\Sapi\FakeProvider;
use Adruvo\EInvoice\Sapi\SapiClient;
use Adruvo\EInvoice\Sapi\Transport;
use Orchestra\Testbench\TestCase;

final class LaravelTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [EInvoiceServiceProvider::class];
    }

    public function testClientIsConfigured(): void
    {
        config(['app.key' => 'base64:' . base64_encode(str_repeat('a', 32))]);
        config(['einvoice.sapi' => ['url' => 'https://ap.example/sapi', 'client_id' => 'a', 'client_secret' => 'b']]);
        self::assertSame(app(SapiClient::class), app(SapiClient::class));
    }

    public function testProviderCanBeReplacedInTests(): void
    {
        config(['app.key' => 'base64:' . base64_encode(str_repeat('a', 32))]);
        config(['einvoice.sapi' => ['url' => 'https://ap.example/sapi', 'client_id' => '', 'client_secret' => '']]);
        $this->app->instance(Transport::class, $provider = new FakeProvider());
        $xml = (string) file_get_contents(__DIR__ . '/../../../tests/fixtures/invoice.xml');
        app(SapiClient::class)->withAccount('a', 'b')->send(EInvoice::fromXml($xml)->invoice);
        self::assertCount(1, $provider->sent);
    }

    public function testCommand(): void
    {
        $file = __DIR__ . '/../../../tests/fixtures/invoice.xml';
        $this->artisan('einvoice:validate', ['file' => $file])->expectsOutput('OK')->assertExitCode(0);
        $this->artisan('einvoice:validate', ['file' => __FILE__])->assertExitCode(1);
    }
}
