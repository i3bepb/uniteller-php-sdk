<?php

namespace Tmconsulting\Uniteller\Tests\Response;

use GuzzleHttp\Psr7\Response;
use Tmconsulting\Uniteller\Cancel\FiscalCancelBuilder;
use Tmconsulting\Uniteller\Confirm\ConfirmBuilder;
use Tmconsulting\Uniteller\Exception\AuthenticationException;
use Tmconsulting\Uniteller\Exception\ErrorException;
use Tmconsulting\Uniteller\Exception\InvalidResponseException;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Order\Order;
use Tmconsulting\Uniteller\Request\ApiEndpoints;
use Tmconsulting\Uniteller\Results\ResultsBuilder;
use Tmconsulting\Uniteller\Results\FiscalResultsBuilder;
use Tmconsulting\Uniteller\Receipt\FiscalReceipt;
use Tmconsulting\Uniteller\Receipt\Enum\Kind;
use Tmconsulting\Uniteller\Receipt\Enum\TypePaymentMethod;
use Tmconsulting\Uniteller\Tests\ResponseTestCase;

class BuilderResponsesTest extends ResponseTestCase
{
    /** @dataProvider orderResponseBuilders */
    public function testCsvResponseReturnsOrders(string $class)
    {
        $body = "OrderNumber;Status;BillNumber;Error_Code\norder123;authorized;00001234;0\norder456;paid;00001235;0";
        $container = $this->responseContainer([new Response(200, [], $body)], function ($request) {
            $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
        });
        $builder = $container->get($class)->setShopId('shop')->setPassword('password');
        $builder->setLogin('login');
        if ($class === ConfirmBuilder::class) {
            $builder->setPassword(str_repeat('p', 80))->setBillNumber('000000001234');
        }
        $orders = $builder->process();
        $this->assertCount(2, $orders);
        $this->assertInstanceOf(Order::class, $orders[0]);
        $this->assertSame('order123', $orders[0]->getOrderNumber());
        $this->assertSame('00001234', $orders[0]->getBillNumber());
        $this->assertSame('order456', $orders[1]->getOrderNumber());
        $this->assertNull($orders[0]->getReceipts());
    }

    public function orderResponseBuilders(): array
    {
        return [[ResultsBuilder::class], [FiscalResultsBuilder::class], [ConfirmBuilder::class]];
    }

    /** @dataProvider orderResponseErrors */
    public function testOrderResponseErrorPreservesExceptionAndHttpContext(string $body)
    {
        $response = new Response(200, [], $body);
        $container = $this->responseContainer([$response]);
        $builder = $container->get(ResultsBuilder::class)->setShopId('shop')->setLogin('login')->setPassword('password');
        try {
            $builder->process();
            $this->fail('Expected authentication exception');
        } catch (AuthenticationException $e) {
            $this->assertSame('Authentication error', $e->getMessage());
            $this->assertSame($response, $e->getResponse());
            $this->assertSame('POST', $e->getRequest()->getMethod());
        }
    }

    public function orderResponseErrors(): array
    {
        return [
            ["ErrorCode;ErrorMessage\n1;Authentication error"],
            ["ErrorMessage\nAuthentication error"],
            ['ERROR: Authentication error'],
            ["\xEF\xBB\xBF \r\nERROR:  Authentication error\r\n"],
        ];
    }

    public function testResultsPreservePendingAuthorizationStatus(): void
    {
        $body = "OrderNumber;Status\norder123;Pending";
        $builder = $this->responseContainer([new Response(200, [], $body)])->get(ResultsBuilder::class);
        $orders = $builder->setShopId('shop')->setLogin('login')->setPassword('password')->process();

        $this->assertSame('pending', $orders[0]->getStatus());
    }

    public function testResultsDistinguishPaymentAndRefundForTheSameOrder(): void
    {
        $body = "OrderNumber;Status;BillNumber\norder123;Paid;00001234\norder123;Refund;00001235";
        $builder = $this->responseContainer([new Response(200, [], $body)])->get(ResultsBuilder::class);
        $builder->setShopId('shop')->setLogin('login')->setPassword('password');
        $orders = $builder->setPaymentsResults(3)->process();

        $this->assertCount(2, $orders);
        $this->assertSame('paid', $orders[0]->getStatus());
        $this->assertSame('refund', $orders[1]->getStatus());
        $this->assertSame('00001235', $orders[1]->getBillNumber());
    }

    public function testFiscalResultsPreserveUnknownTextError(): void
    {
        $response = new Response(200, [], 'ERROR: Invalid login or password');
        $builder = $this->responseContainer([$response])->get(FiscalResultsBuilder::class);
        $builder->setShopId('shop')->setLogin('login')->setPassword('password');

        try {
            $builder->process();
            $this->fail('Expected Uniteller error');
        } catch (ErrorException $e) {
            $this->assertSame('Invalid login or password', $e->getMessage());
            $this->assertSame($response, $e->getResponse());
            $this->assertSame(ApiEndpoints::FISCAL_RESULTS, (string)$e->getRequest()->getUri());
        }
    }

    /** @dataProvider invalidResultsResponses */
    public function testResultsRejectInvalidResponse(string $body): void
    {
        $builder = $this->responseContainer([new Response(200, [], $body)])->get(ResultsBuilder::class);
        $builder->setShopId('shop')->setLogin('login')->setPassword('password');

        $this->expectException(InvalidResponseException::class);
        $builder->process();
    }

    public function invalidResultsResponses(): array
    {
        return [
            ['<html>Bad gateway</html>'],
            ["<html>\n<body>\n</body>\n</html>"],
            [" \r\n<!DOCTYPE html>\n<html>Unavailable</html>"],
            ['Service unavailable'],
            ["Gateway\nUnavailable"],
            ['{"error":"unavailable"}'],
            ['ERROR:  '],
            ["OrderNumber;Status\norder123"],
            ["OrderNumber;Status\norder123;paid;extra"],
            ["OrderNumber;Status\norder123;\"paid"],
            ["OrderNumber;Status\norder123;paid\norder456;\"paid"],
        ];
    }

    /** @dataProvider emptyResultsResponses */
    public function testResultsAcceptEmptySelection(string $body): void
    {
        $builder = $this->responseContainer([new Response(200, [], $body)])->get(ResultsBuilder::class);
        $builder->setShopId('shop')->setLogin('login')->setPassword('password');

        $this->assertSame([], $builder->process());
    }

    public function emptyResultsResponses(): array
    {
        return [[''], [" \r\n"], ["Status\r\n"], ['Response_Code'], ["OrderNumber;Status\r\n\r\n"]];
    }

    public function testOperationsKeepTheirOwnResponseFormatInOneContainer()
    {
        $container = $this->responseContainer([
            new Response(200, [], "OrderNumber;Status\nfirst;authorized"),
            new Response(200, [], '<response><Result>11</Result><ErrorMessage>Invalid ReceiptSignature</ErrorMessage></response>'),
            new Response(200, [], "OrderNumber;Status\nlast;paid"),
        ]);
        $builder = $container->get(ResultsBuilder::class)->setShopId('shop')->setLogin('login')->setPassword('password');
        $this->assertSame('first', $builder->process()[0]->getOrderNumber());
        $this->assertSame(11, $this->fiscalBuilder($container)->process()->getResult());
        $this->assertSame('last', $builder->process()[0]->getOrderNumber());
    }

    public function testCancelJsonReturnsTypedResultWithReceipts()
    {
        $expectedReceipt = null;
        $container = $this->responseContainer(
            [new Response(200, [], $this->getStubContents('responseCancelWithReceipt', 'json'))],
            function ($request) use (&$expectedReceipt) {
                parse_str((string)$request->getBody(), $parameters);
                $this->assertSame($expectedReceipt, $parameters['Receipt']);
                $expectedSignature = strtoupper(hash('sha256',
                    hash('sha256', 'order123') . '&' . hash('sha256', 'shop') . '&'
                    . hash('sha256', '20.00') . '&' . hash('sha256', $expectedReceipt) . '&'
                    . hash('sha256', 'password')
                ));
                $this->assertSame($expectedSignature, $parameters['Signature']);
            }
        );
        $builder = $container->get(FiscalCancelBuilder::class)
            ->setShopId('shop')->setOrderId('order123')->setPassword('password')->setSubtotal('20.00');
        // ReceiptParameter accepts the receipt domain object, not its Base64 representation.
        $receipts = (new \Tmconsulting\Uniteller\Request\ParserReceiptFromBase64())->parse(base64_encode(json_encode($this->receiptData())));
        $builder->setReceipt($receipts[0]);
        $expectedReceipt = $builder->getReceipt();
        $result = $builder->process();
        $this->assertSame('00', $result->getCode());
        $this->assertSame('canceled', $result->getRawStatus());
        $this->assertInstanceOf(FiscalReceipt::class, $result->getReceipts()[0]);
    }

    /** @dataProvider zeroSubtotals */
    public function testCancelAdditionalPaymentWithReceiptIncludesZeroInRequestAndSignature($subtotal): void
    {
        $expectedReceipt = null;
        $container = $this->responseContainer(
            [new Response(200, [], $this->getStubContents('responseCancelWithReceipt', 'json'))],
            function ($request) use (&$expectedReceipt, $subtotal) {
                parse_str((string)$request->getBody(), $parameters);
                $this->assertCount(5, $parameters);
                $this->assertSame((string)$subtotal, $parameters['Subtotal']);
                $this->assertSame($expectedReceipt, $parameters['Receipt']);
                $expectedSignature = strtoupper(hash('sha256',
                    hash('sha256', 'order123') . '&' . hash('sha256', 'shop') . '&'
                    . hash('sha256', (string)$subtotal) . '&' . hash('sha256', $expectedReceipt) . '&'
                    . hash('sha256', 'password')
                ));
                $this->assertSame($expectedSignature, $parameters['Signature']);
            }
        );
        $receiptData = $this->receiptData()[0];
        $receiptData['payments'] = [[
            'kind' => Kind::ADDITIONAL, 'type' => TypePaymentMethod::CASH, 'amount' => $receiptData['total'],
        ]];
        $receipts = (new \Tmconsulting\Uniteller\Request\ParserReceiptFromBase64())->parse(base64_encode(json_encode([$receiptData])));
        $builder = $container->get(FiscalCancelBuilder::class)
            ->setShopId('shop')->setOrderId('order123')->setPassword('password')
            ->setSubtotal($subtotal)->setReceipt($receipts[0]);
        $expectedReceipt = $builder->getReceipt();

        $this->assertTrue($builder->hasSubtotal());
        $this->assertSame('00', $builder->process()->getCode());
    }

    /** @dataProvider zeroSubtotals */
    public function testCancelZeroSubtotalWithoutReceiptIsRejectedBeforeSending($subtotal): void
    {
        $builder = $this->responseContainer([])->get(FiscalCancelBuilder::class)
            ->setShopId('shop')->setOrderId('order123')->setPassword('password')->setSubtotal($subtotal);

        $this->expectException(NotValidParameterException::class);
        $this->expectExceptionMessage('Invalid Subtotal: amount must be greater than zero without Receipt.');
        $builder->process();
    }

    public function zeroSubtotals(): array
    {
        return [[0], ['0'], ['0.0'], ['0.00']];
    }

    public function testCancelFullPaymentWithReceiptOmitsSubtotalFromRequestAndSignature(): void
    {
        $expectedReceipt = null;
        $container = $this->responseContainer(
            [new Response(200, [], $this->getStubContents('responseCancelWithReceipt', 'json'))],
            function ($request) use (&$expectedReceipt) {
                parse_str((string)$request->getBody(), $parameters);
                $this->assertCount(4, $parameters);
                $this->assertSame('order123', $parameters['OrderID']);
                $this->assertSame('shop', $parameters['UPID']);
                $this->assertSame($expectedReceipt, $parameters['Receipt']);
                $this->assertArrayNotHasKey('Subtotal', $parameters);
                $this->assertArrayNotHasKey('Password', $parameters);
                $expectedSignature = strtoupper(hash('sha256',
                    hash('sha256', 'order123') . '&' . hash('sha256', 'shop') . '&'
                    . hash('sha256', $expectedReceipt) . '&' . hash('sha256', 'password')
                ));
                $this->assertSame($expectedSignature, $parameters['Signature']);
            }
        );
        $receipts = (new \Tmconsulting\Uniteller\Request\ParserReceiptFromBase64())->parse(base64_encode(json_encode($this->receiptData())));
        $builder = $container->get(FiscalCancelBuilder::class)
            ->setShopId('shop')->setOrderId('order123')->setPassword('password')->setReceipt($receipts[0]);
        $expectedReceipt = $builder->getReceipt();

        $this->assertFalse($builder->hasSubtotal());
        $result = $builder->process();
        $this->assertSame('00', $result->getCode());
        $this->assertSame('canceled', $result->getRawStatus());
        $this->assertInstanceOf(FiscalReceipt::class, $result->getReceipts()[0]);
    }

    public function testCancelWithoutReceiptRequiresSubtotal(): void
    {
        $builder = $this->responseContainer([])->get(FiscalCancelBuilder::class)
            ->setShopId('shop')->setOrderId('order123')->setPassword('password');

        $this->expectException(\Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException::class);
        $this->expectExceptionMessage('Parameter Subtotal empty or not set');
        $builder->process();
    }

    public function testCancelPreauthorizationWithoutReceiptSendsSignedRequestAndParsesJson(): void
    {
        $responseData = ['Code' => '00', 'Note' => 'Operation completed', 'Status' => 'canceled', 'Balance' => '0.00'];
        $container = $this->responseContainer(
            [new Response(200, ['Content-Type' => 'application/json'], json_encode($responseData))],
            function ($request) {
                $this->assertSame('POST', $request->getMethod());
                $this->assertSame(ApiEndpoints::FISCAL_CANCEL, (string)$request->getUri());
                $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
                parse_str((string)$request->getBody(), $parameters);
                $this->assertCount(4, $parameters);
                $this->assertSame('order123', $parameters['OrderID']);
                $this->assertSame('shop', $parameters['UPID']);
                $this->assertSame('20.00', $parameters['Subtotal']);
                $this->assertArrayNotHasKey('Receipt', $parameters);
                $this->assertArrayNotHasKey('Password', $parameters);
                $expectedSignature = strtoupper(hash('sha256',
                    hash('sha256', 'order123') . '&' . hash('sha256', 'shop') . '&'
                    . hash('sha256', '20.00') . '&' . hash('sha256', 'password')
                ));
                $this->assertSame($expectedSignature, $parameters['Signature']);
            }
        );
        $builder = $container->get(FiscalCancelBuilder::class)
            ->setShopId('shop')->setOrderId('order123')->setPassword('password')->setSubtotal('20.00');

        $this->assertFalse($builder->hasReceipt());
        $this->assertSame($responseData, $builder->process()->toArray());
        $this->assertFalse($builder->hasReceipt());
    }

    public function testFiscalCsvResultsDecodeReceiptAfterFormatParsing()
    {
        $receipt = base64_encode(json_encode($this->receiptData()));
        $container = $this->responseContainer([new Response(200, [], "OrderNumber;Receipt\norder123;" . $receipt)]);
        $builder = $container->get(FiscalResultsBuilder::class)
            ->setShopId('shop')->setLogin('login')->setPassword('password');
        $orders = $builder->process();
        $this->assertInstanceOf(Order::class, $orders[0]);
        $this->assertInstanceOf(FiscalReceipt::class, $orders[0]->getReceipts()[0]);
    }

    public function testCancelJsonErrorPreservesLegacyException()
    {
        $response = new Response(200, [], '{"Code":"1","Note":"Authentication error"}');
        $container = $this->responseContainer([$response]);
        $receipts = (new \Tmconsulting\Uniteller\Request\ParserReceiptFromBase64())->parse(base64_encode(json_encode($this->receiptData())));
        $builder = $container->get(FiscalCancelBuilder::class)
            ->setShopId('shop')->setOrderId('order123')->setPassword('password')->setSubtotal('20.00')->setReceipt($receipts[0]);
        $this->expectException(AuthenticationException::class);
        $builder->process();
    }

}
