<?php

namespace Tmconsulting\Uniteller\Tests\Cancel;

use GuzzleHttp\Psr7\Response;
use Tmconsulting\Uniteller\Cancel\FiscalCancelBuilder;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Request\ApiEndpoints;
use Tmconsulting\Uniteller\Request\Format;
use Tmconsulting\Uniteller\Tests\ResponseTestCase;
use Tmconsulting\Uniteller\Uniteller;

class FiscalCancelBuilderTest extends ResponseTestCase
{
    public function testCancellationWithoutReceiptUsesFiscalRequestParameters(): void
    {
        $container = $this->responseContainer(
            [new Response(200, [], '{"Code":"00","Status":"canceled"}')],
            function ($request) {
                $this->assertSame(ApiEndpoints::FISCAL_CANCEL, (string)$request->getUri());
                $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
                parse_str((string)$request->getBody(), $parameters);
                $this->assertSame([
                    'OrderID' => 'order9',
                    'UPID' => '2134423',
                    'Subtotal' => '10.05',
                    'Signature' => strtoupper(hash('sha256', implode('&', [
                        hash('sha256', 'order9'),
                        hash('sha256', '2134423'),
                        hash('sha256', '10.05'),
                        hash('sha256', 'password'),
                    ]))),
                ], $parameters);
            }
        );
        $builder = $container->get(FiscalCancelBuilder::class)
            ->setOrderId('order9')->setShopId('2134423')->setPassword('password')->setSubtotal('10.05');

        $this->assertSame(Format::JSON, $builder->getResponseFormat());
        $this->assertSame(['Code' => '00', 'Status' => 'canceled'], $builder->process());
    }

    public function testCancellationWithoutReceiptRequiresSubtotal(): void
    {
        $builder = (new Uniteller())->fiscalCancel()
            ->setOrderId('order9')->setShopId('2134423')->setPassword('password');

        $this->expectException(RequiredParameterException::class);
        $this->expectExceptionMessage('Subtotal');
        $builder->toArray();
    }
}
