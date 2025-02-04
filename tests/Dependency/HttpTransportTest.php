<?php

namespace Tmconsulting\Uniteller\Tests\Dependency;

use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Tmconsulting\Uniteller\Dependency\Container;
use Tmconsulting\Uniteller\Exception\Configuration\ConfigurationException;
use Tmconsulting\Uniteller\Request\RequestManager;
use Tmconsulting\Uniteller\Tests\TestCase;
use Tmconsulting\Uniteller\Uniteller;

class HttpTransportTest extends TestCase
{
    /** @dataProvider networkOperations */
    public function testNetworkOperationsRequireTransport(string $operation): void
    {
        $builder = (new Uniteller())->{$operation}()->setShopId('shop')->setPassword('test-password');
        if ($operation === 'paymentRegistration') {
            $builder->setSubtotal('10.00')->setUrlReturn('https://merchant.test/return');
        }

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('withHttpTransport()');
        $builder->process();
    }

    public function networkOperations(): array
    {
        return [
            ['results'], ['fiscalResults'], ['confirm'], ['fiscalConfirm'],
            ['cancel'], ['fiscalCancel'], ['recurrentContinuePayment'], ['paymentRegistration'],
        ];
    }

    /** @dataProvider requiredTransportInterfaces */
    public function testIncompleteTransportReportsMissingInterface(string $missing): void
    {
        $factory = new HttpFactory();
        $bindings = [
            RequestFactoryInterface::class => $factory,
            StreamFactoryInterface::class => $factory,
            ClientInterface::class => $this->createMock(ClientInterface::class),
        ];
        unset($bindings[$missing]);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage($missing);
        (new Container($bindings))->get(RequestManager::class);
    }

    public function requiredTransportInterfaces(): array
    {
        return [[RequestFactoryInterface::class], [StreamFactoryInterface::class], [ClientInterface::class]];
    }

    public function testIncorrectBindingRaisesConfigurationException(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Invalid HTTP transport binding');
        (new Container([RequestFactoryInterface::class => new \stdClass()]))->get(RequestManager::class);
    }

    public function testLocalPaymentLinkDoesNotRequireTransport(): void
    {
        $url = (new Uniteller())->payment()
            ->setShopId('shop')->setPassword('test-password')->setOrderId('order1')
            ->setSubtotal('10.00')->setUrlReturn('https://merchant.test/return')->process()->getUrl();

        $this->assertStringContainsString('https://wpay.uniteller.ru/pay?', $url);
    }
}
