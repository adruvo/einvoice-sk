<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Bundle\Tests;

use Adruvo\EInvoice\Bundle\AdruvoEInvoiceBundle;
use Adruvo\EInvoice\Sapi\SapiClient;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;

final class BundleTest extends TestCase
{
    public function testBundleWorksInAnApplication(): void
    {
        $kernel = new class ('test', true) extends Kernel {
            public function registerBundles(): iterable
            {
                return [new FrameworkBundle(), new AdruvoEInvoiceBundle()];
            }

            public function registerContainerConfiguration(LoaderInterface $loader): void
            {
                $loader->load(static function (ContainerBuilder $container): void {
                    $container->loadFromExtension('framework', ['test' => true, 'secret' => 'x', 'http_method_override' => false]);
                    $container->loadFromExtension('einvoice', ['sapi' => [
                        'url' => 'https://ap.example/sapi', 'client_id' => 'a', 'client_secret' => 'b',
                    ]]);
                    $container->setAlias('client', SapiClient::class)->setPublic(true);
                });
            }

            public function getProjectDir(): string
            {
                return sys_get_temp_dir() . '/einvoice-bundle-test';
            }
        };
        $kernel->boot();
        self::assertInstanceOf(SapiClient::class, $kernel->getContainer()->get('client'));

        $command = new CommandTester((new Application($kernel))->find('einvoice:validate'));
        self::assertSame(0, $command->execute(['file' => __DIR__ . '/../../../tests/fixtures/invoice.xml']));
        self::assertSame("OK", trim($command->getDisplay()));
        restore_exception_handler();
    }
}
