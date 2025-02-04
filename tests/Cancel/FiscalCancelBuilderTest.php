<?php

namespace Tmconsulting\Uniteller\Tests\Cancel;

use GuzzleHttp\Psr7\Response;
use Tmconsulting\Uniteller\Cancel\FiscalCancelBuilder;
use Tmconsulting\Uniteller\Cancel\FiscalCancelResult;
use Tmconsulting\Uniteller\Exception\InvalidResponseException;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Order\Status;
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
        $result = $builder->process();
        $this->assertInstanceOf(FiscalCancelResult::class, $result);
        $this->assertSame(['Code' => '00', 'Status' => 'canceled'], $result->toArray());
        $this->assertSame(Status::CANCELLED, $result->getStatus());
    }

    public function testAsynchronousRefundDoesNotRequireReceiptOrCancelledStatus(): void
    {
        $container = $this->responseContainer([
            new Response(200, [], '{"Code":"00","Note":"","Status":"Paid","Balance":"10.05","Receipt":""}'),
        ]);
        $result = $container->get(FiscalCancelBuilder::class)
            ->setOrderId('order9')->setShopId('shop')->setPassword('password')->setSubtotal('10.05')->process();
        $this->assertSame('00', $result->getCode());
        $this->assertSame('', $result->getNote());
        $this->assertSame(Status::PAID, $result->getStatus());
        $this->assertSame('Paid', $result->getRawStatus());
        $this->assertSame('10.05', $result->getBalance());
        $this->assertSame([], $result->getReceipts());
    }

    /** @dataProvider invalidResponses */
    public function testRejectsMalformedCancellationResponse(string $response): void
    {
        $container = $this->responseContainer([new Response(200, [], $response)]);
        $this->expectException(InvalidResponseException::class);
        $container->get(FiscalCancelBuilder::class)
            ->setOrderId('order9')->setShopId('shop')->setPassword('password')->setSubtotal('10.05')->process();
    }

    public function invalidResponses(): array
    {
        return [
            ['{}'], ['{"Code":""}'], ['{"Code":"bad"}'], ['{"Code":[]}'],
            ['{"Code":"00","Receipt":[]}'], ['{"Code":"00","Receipt":"not-base64"}'],
            ['{"Code":"00","Status":[]}'], ['{"Code":"00","Balance":[]}'],
        ];
    }

    /** @dataProvider tooLongIdentifiers */
    public function testRejectsTooLongIdentifiers(string $setter, int $length): void
    {
        $this->expectException(NotValidParameterException::class);
        (new Uniteller())->fiscalCancel()->{$setter}(str_repeat('a', $length));
    }

    public function tooLongIdentifiers(): array
    {
        return [['setOrderId', 65], ['setShopId', 17]];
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
