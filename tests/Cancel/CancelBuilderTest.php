<?php

namespace Tmconsulting\Uniteller\Tests\Cancel;

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Tmconsulting\Uniteller\Cancel\CancelBuilder;
use Tmconsulting\Uniteller\Exception\AuthenticationException;
use Tmconsulting\Uniteller\Exception\ErrorException;
use Tmconsulting\Uniteller\Exception\InvalidResponseException;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Order\Status;
use Tmconsulting\Uniteller\Parameter\Enum\Currency;
use Tmconsulting\Uniteller\Parameter\Enum\Language;
use Tmconsulting\Uniteller\Parameter\Enum\RVRReason;
use Tmconsulting\Uniteller\Parameter\Enum\SFields;
use Tmconsulting\Uniteller\Request\ApiEndpoints;
use Tmconsulting\Uniteller\Request\Format;
use Tmconsulting\Uniteller\Tests\ResponseTestCase;
use Tmconsulting\Uniteller\Uniteller;

class CancelBuilderTest extends ResponseTestCase
{
    public function testFullCancellationByOrderIdOmitsOptionalParameters(): void
    {
        $builder = (new Uniteller())->cancel()
            ->setOrderId('order9')->setShopId('2134423')->setPassword('password')->setLogin('login');

        $this->assertInstanceOf(CancelBuilder::class, $builder);
        $this->assertSame(Format::CSV, $builder->getResponseFormat());
        $signature = $this->signature(['order9', '2134423', 'password']);
        $this->assertSame($signature, $builder->getSignature());
        $this->assertSame([
            'OrderID' => 'order9',
            'Shop_ID' => '2134423',
            'Signature' => $signature,
        ], $builder->toArray());
    }

    public function testFullCancellationDoesNotReusePreviousPartialCancellationAmount(): void
    {
        $uniteller = new Uniteller();
        $partial = $uniteller->cancel()
            ->setOrderId('order1')->setShopId('2134423')->setPassword('password')->setSubtotal('29.00');
        $this->assertSame('29.00', $partial->toArray()['Subtotal_P']);

        $full = $uniteller->cancel()
            ->setOrderId('order2')->setShopId('2134423')->setPassword('password');

        $this->assertArrayNotHasKey('Subtotal_P', $full->toArray());
        $this->assertNotSame($partial, $full);
    }

    public function testPartialCancellationByOrderIdSendsSignedRequestAndParsesCsv(): void
    {
        $body = "OrderNumber;BillNumber;Status\norder9;000123456789;partly canceled";
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->once())->method('sendRequest')->willReturnCallback(function ($request) use ($body) {
            $this->assertSame('POST', $request->getMethod());
            $this->assertSame('https://wpay.uniteller.ru/unblock/', (string)$request->getUri());
            $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
            parse_str((string)$request->getBody(), $parameters);
            $this->assertSame([
                'OrderID' => 'order9',
                'Shop_ID' => '2134423',
                'Subtotal_P' => '20.05',
                'Currency' => 'RUB',
                'RVRReason' => '2',
                'Language' => 'en',
                'S_FIELDS' => 'BillNumber;OrderNumber;Status',
                'Signature' => $this->signature([
                    'order9', '2134423', '20.05', 'RUB', '2', 'en', 'BillNumber;OrderNumber;Status', 'password',
                ]),
            ], $parameters);

            return new Response(200, [], $body);
        });
        $httpFactory = new HttpFactory();
        $builder = (new Uniteller())->withHttpTransport($client, $httpFactory, $httpFactory)->cancel()
            ->setOrderId('order9')->setShopId('2134423')->setPassword('password')->setSubtotal('20.05')
            ->setCurrency(Currency::RUB)->setRVRReason(RVRReason::CARDHOLDER)
            ->setLanguage(Language::EN)->setSFields([SFields::STATUS, SFields::BILL_NUMBER, SFields::ORDER_NUMBER]);

        $orders = $builder->process();
        $this->assertCount(1, $orders);
        $this->assertSame('order9', $orders[0]->getOrderNumber());
        $this->assertSame('000123456789', $orders[0]->getBillNumber());
        $this->assertSame(Status::PARTLY_CANCELLED, $orders[0]->getStatus());
    }

    public function testCancellationByBillnumberUsesCredentialsAndParsesCsv(): void
    {
        $container = $this->responseContainer(
            [new Response(200, [], "OrderNumber;Status;BillNumber\norder9;canceled;000123456789")],
            function ($request) {
                $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
                $this->assertSame(ApiEndpoints::CANCEL, (string)$request->getUri());
                parse_str((string)$request->getBody(), $parameters);
                $this->assertSame([
                    'Shop_ID' => '2134423',
                    'Billnumber' => '000123456789',
                    'Login' => '1',
                    'Password' => 'test password & symbols',
                ], $parameters);
            }
        );
        $builder = $container->get(CancelBuilder::class)
            ->setBillNumber('000123456789')->setShopId('2134423')->setPassword('test password & symbols')->setLogin(1);

        $orders = $builder->process();
        $this->assertCount(1, $orders);
        $this->assertSame('000123456789', $orders[0]->getBillNumber());
        $this->assertSame(Status::CANCELLED, $orders[0]->getStatus());
    }

    /** @dataProvider errorResponses */
    public function testProviderErrorsAreRaisedWithHttpContext(string $body): void
    {
        $response = new Response(200, [], $body);
        $builder = $this->responseContainer([$response])->get(CancelBuilder::class)
            ->setOrderId('order9')->setShopId('2134423')->setPassword('password');

        try {
            $builder->process();
            $this->fail('Expected an authentication exception.');
        } catch (AuthenticationException $e) {
            $this->assertSame('Authentication error', $e->getMessage());
            $this->assertSame($response, $e->getResponse());
            $this->assertSame(ApiEndpoints::CANCEL, (string)$e->getRequest()->getUri());
        }
    }

    public function errorResponses(): array
    {
        return [
            ["ErrorCode;ErrorMessage\n1;Authentication error"],
            ["firstcode;secondcode\n1;Authentication error"],
            ['ERROR: Authentication error'],
        ];
    }

    /** @dataProvider cancellationErrors */
    public function testCancellationErrorsPreserveProviderCode(string $body, int $code): void
    {
        $response = new Response(200, [], $body);
        $builder = $this->responseContainer([$response])->get(CancelBuilder::class)
            ->setShopId('shop')->setPassword('secret')->setOrderId('order');
        try {
            $builder->process();
            $this->fail('Expected Uniteller cancellation error');
        } catch (ErrorException $error) {
            $this->assertSame($code, $error->getErrorCode());
            $this->assertSame($response, $error->getResponse());
        }
    }

    public function cancellationErrors(): array
    {
        return [
            ['ERROR: The order has already been cancelled', 16],
            ['ERROR: Authorization reversal is not allowed', 17],
            ['ERROR: Partial return is not supported', 35],
            ["ErrorCode;ErrorMessage\n35;Partial return is not supported", 35],
            ["firstcode;secondcode\n16;The order has already been cancelled", 16],
        ];
    }

    /** @dataProvider invalidCancellationResponses */
    public function testInvalidCancellationResponse(string $body): void
    {
        $builder = $this->responseContainer([new Response(200, [], $body)])->get(CancelBuilder::class);
        $this->expectException(InvalidResponseException::class);
        $builder->setShopId('shop')->setOrderId('order')->setPassword('secret')->process();
    }

    public function invalidCancellationResponses(): array
    {
        return [
            [''], ["OrderNumber;Status\n"], ["OrderNumber;Status\nother;canceled"],
            ["ErrorCode;ErrorMessage\nbad;Invalid code"], ["firstcode;secondcode\nbad;Invalid code"],
        ];
    }

    public function testAsynchronousSbpRefundCanReturnPaidAndZeroTotalWithoutOrderNumber(): void
    {
        $response = new Response(200, [], "Status;Total\nPaid;0");
        $builder = $this->responseContainer([$response])->get(CancelBuilder::class);
        $orders = $builder->setShopId('shop')->setPassword('secret')->setOrderId('order')
            ->setSFields([SFields::STATUS, SFields::TOTAL])->process();
        $this->assertSame(Status::PAID, $orders[0]->getStatus());
        $this->assertSame('0', $orders[0]->getTotal());
    }

    public function testSwitchingIdentifierAndClearingAmountUpdatesSignature(): void
    {
        $builder = (new Uniteller())->cancel()->setShopId('shop')->setLogin('login')->setPassword('secret')
            ->setBillNumber('2020060331743')->setSubtotal('0.01')->setRVRReason(RVRReason::FRAUD);
        $this->assertNull($builder->getSignature());
        $this->assertSame([
            'Shop_ID' => 'shop', 'Subtotal_P' => '0.01', 'RVRReason' => 3,
            'Billnumber' => '2020060331743', 'Login' => 'login', 'Password' => 'secret',
        ], $builder->toArray());
        $builder->setBillNumber(null)->setOrderId('0')->setSubtotal(null)->setRVRReason(RVRReason::SHOP);
        $this->assertSame([
            'OrderID' => '0', 'Shop_ID' => 'shop', 'RVRReason' => 1,
            'Signature' => $this->signature(['0', 'shop', '1', 'secret']),
        ], $builder->toArray());
    }

    /** @dataProvider invalidRequests */
    public function testInvalidRequestDoesNotReachTransport(array $fields, string $exception, string $name): void
    {
        $builder = $this->responseContainer([])->get(CancelBuilder::class);
        $this->expectException($exception);
        $this->expectExceptionMessage($name);
        foreach ($fields + ['setShopId' => 'shop', 'setPassword' => 'secret'] as $method => $value) {
            $builder->$method($value);
        }
        $builder->process();
    }

    public function invalidRequests(): array
    {
        $required = RequiredParameterException::class;
        $invalid = NotValidParameterException::class;
        $order = ['setOrderId' => 'order'];
        return [
            [[], $required, 'OrderID'],
            [['setBillNumber' => '000123456789'], $required, 'Login'],
            [$order + ['setShopId' => null], $required, 'Shop_ID'],
            [$order + ['setPassword' => null], $required, 'Password'],
            [['setOrderId' => str_repeat('o', 128)], $invalid, 'OrderID'],
            [$order + ['setShopId' => str_repeat('s', 65)], $invalid, 'Shop_ID'],
            [$order + ['setSubtotal' => '0.00'], $invalid, 'Subtotal_P'],
            [$order + ['setSubtotal' => '0.001'], $invalid, 'Subtotal_P'],
            [$order + ['setSubtotal' => -1], $invalid, 'Subtotal_P'],
            [$order + ['setSubtotal' => 1.1], $invalid, 'Subtotal_P'],
            [$order + ['setRVRReason' => 4], $invalid, 'RVRReason'],
            [$order + ['setCurrency' => 'XXX'], $invalid, 'Currency'],
        ];
    }

    public function testCancellationRequiresAnUnambiguousIdentifier(): void
    {
        $builder = (new Uniteller())->cancel()
            ->setOrderId('order9')->setBillNumber('000123456789')->setShopId('2134423')->setPassword('password');

        $this->expectException(NotValidParameterException::class);
        $builder->toArray();
    }

    private function signature(array $values): string
    {
        $hashes = array_map(static function (string $value): string {
            return hash('sha256', $value);
        }, $values);

        return strtoupper(hash('sha256', implode('&', $hashes)));
    }
}
