<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Bundle;

use Adruvo\EInvoice\Peppol\ParticipantLookup;
use Adruvo\EInvoice\Sapi\SapiClient;
use Adruvo\EInvoice\Sapi\StreamTransport;
use Adruvo\EInvoice\Sapi\TokenStore;
use Adruvo\EInvoice\Sapi\Transport;
use Adruvo\EInvoice\Validation\SlovakValidator;
use Adruvo\EInvoice\Validation\Validator;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class AdruvoEInvoiceBundle extends AbstractBundle
{
    protected string $extensionAlias = 'einvoice';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()->children()
            ->arrayNode('sapi')->children()
                ->scalarNode('url')->isRequired()->end()
                ->scalarNode('client_id')->defaultValue('')->end()
                ->scalarNode('client_secret')->defaultValue('')->end()
            ->end()->end()
        ->end();
    }

    /** @param array{sapi?: array{url: string, client_id: string, client_secret: string}} $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services();
        $services->set(Validator::class, SlovakValidator::class);
        $services->set(Transport::class, StreamTransport::class);
        $services->set(ValidateCommand::class)->args([service(Validator::class)])->tag('console.command');

        $services->set(ParticipantLookup::class)->args([service(Transport::class)]);

        if (isset($config['sapi'])) {
            $services->set(TokenStore::class, CacheTokenStore::class)->args([service('cache.app')]);
            $services->set(SapiClient::class)->args([
                $config['sapi']['url'],
                $config['sapi']['client_id'],
                $config['sapi']['client_secret'],
                service(Transport::class),
                service(Validator::class),
                service(TokenStore::class),
            ]);
        }
    }
}
