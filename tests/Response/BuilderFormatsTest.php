<?php

namespace Tmconsulting\Uniteller\Tests\Response;

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Tmconsulting\Uniteller\Exception\Parameter\ParameterNotRegisteredException;
use Tmconsulting\Uniteller\Order\Order;
use Tmconsulting\Uniteller\Tests\TestCase;
use Tmconsulting\Uniteller\Uniteller;

class BuilderFormatsTest extends TestCase
{
    /** @dataProvider resultsOperations */
    public function testResultsRequestAndParseCsvWithoutConsumerFormat(string $operation): void
    {
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->once())->method('sendRequest')->willReturnCallback(function ($request) {
            parse_str((string)$request->getBody(), $parameters);
            $this->assertSame('1', $parameters['Format']);
            $this->assertSame('1', $parameters['Header1']);
            $this->assertSame(';', $parameters['Delimiter']);
            $this->assertArrayNotHasKey('ZipFlag', $parameters);
            $this->assertArrayNotHasKey('Header', $parameters);

            return new Response(200, [], "OrderNumber;Status\r\norder123;authorized");
        });
        $factory = new HttpFactory();
        $sdk = (new Uniteller())->withHttpTransport($client, $factory, $factory);

        $orders = $sdk->$operation()->setShopId('shop')->setLogin('login')->setPassword('test-password')->process();

        $this->assertCount(1, $orders);
        $this->assertInstanceOf(Order::class, $orders[0]);
        $this->assertSame('order123', $orders[0]->getOrderNumber());
    }

    public function resultsOperations(): array
    {
        return [['results'], ['fiscalResults']];
    }

    /** @dataProvider removedFormatOptions */
    public function testExchangeOptionsAreNotConfigurable(string $operation, string $setter, $value): void
    {
        $this->expectException(ParameterNotRegisteredException::class);
        (new Uniteller())->$operation()->$setter($value);
    }

    public function removedFormatOptions(): array
    {
        return [
            ['results', 'setFormat', 'xml'],
            ['fiscalResults', 'setFormat', 'soap'],
            ['confirm', 'setFormat', 'csv'],
            ['cancel', 'setFormat', 'xml'],
            ['payment', 'setCallbackFormat', 'json'],
            ['paymentRegistration', 'setCallbackFormat', 'json'],
            ['recurrentContinuePayment', 'setCallbackFormat', 'json'],
            ['results', 'setZipFlag', 2],
            ['results', 'setHeader', 1],
            ['results', 'setHeader1', 0],
            ['results', 'setDelimiter', ','],
            ['results', 'setOpenDelimiter', '['],
            ['results', 'setCloseDelimiter', ']'],
            ['results', 'setRowDelimiter', '10'],
        ];
    }
}
