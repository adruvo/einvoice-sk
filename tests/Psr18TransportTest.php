<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Tests;

use Adruvo\EInvoice\Sapi\Psr18Transport;
use Adruvo\EInvoice\Sapi\SapiException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class Psr18TransportTest extends TestCase
{
    public ?RequestInterface $sent = null;

    private function transport(?\Throwable $error = null): Psr18Transport
    {
        $factory = new Psr17Factory();
        $client = new class ($this, $error) implements ClientInterface {
            public function __construct(private readonly Psr18TransportTest $test, private readonly ?\Throwable $error) {}

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->test->sent = $request;

                return $this->error === null ? new Response(202, [], '{"ok":true}') : throw $this->error;
            }
        };

        return new Psr18Transport($client, $factory, $factory);
    }

    public function testRequestIsPassedOn(): void
    {
        $answer = $this->transport()->request('POST', 'https://ap.example/a?b=1', ['Authorization' => 'Bearer t'], '{"x":1}');

        self::assertSame([202, '{"ok":true}'], $answer);
        self::assertNotNull($this->sent);
        self::assertSame(['POST', 'https://ap.example/a?b=1', 'Bearer t', '{"x":1}'], [
            $this->sent->getMethod(), (string) $this->sent->getUri(), $this->sent->getHeaderLine('Authorization'), (string) $this->sent->getBody(),
        ]);
    }

    public function testOnlyNetworkErrorsAreRetried(): void
    {
        $network = new class ('Down') extends \RuntimeException implements NetworkExceptionInterface {
            public function getRequest(): RequestInterface
            {
                return (new Psr17Factory())->createRequest('GET', 'https://ap.example');
            }
        };
        $invalid = new class ('Bad') extends \RuntimeException implements RequestExceptionInterface {
            public function getRequest(): RequestInterface
            {
                return (new Psr17Factory())->createRequest('GET', 'https://ap.example');
            }
        };
        $retryable = [];
        foreach ([$network, $invalid] as $error) {
            try {
                $this->transport($error)->request('GET', 'https://ap.example/a', [], null);
            } catch (SapiException $e) {
                $retryable[] = $e->retryable;
            }
        }
        self::assertSame([true, false], $retryable);
    }
}
