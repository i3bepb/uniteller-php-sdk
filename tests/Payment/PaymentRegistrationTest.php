<?php

namespace Tmconsulting\Uniteller\Tests\Payment;

use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Client\ClientInterface;
use Tmconsulting\Uniteller\Exception\Configuration\ConfigurationException;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Exception\InvalidResponseException;
use Tmconsulting\Uniteller\Exception\OperationFailedException;
use Tmconsulting\Uniteller\Exception\PaymentRegistrationException;
use Tmconsulting\Uniteller\Payment\PaymentLink;
use Tmconsulting\Uniteller\Payment\PaymentRegistrationBuilder;
use Tmconsulting\Uniteller\Payment\PaymentRegistrationResult;
use Tmconsulting\Uniteller\Request\ParserReceiptFromBase64;
use Tmconsulting\Uniteller\Tests\ResponseTestCase;
use Tmconsulting\Uniteller\Uniteller;

class PaymentRegistrationTest extends ResponseTestCase
{
    /** @dataProvider regularOperations */
    public function testRegisterAndBuildPaymentFormUrl(string $code, string $operation, array $options): void
    {
        $link = 'https://pay.example/order/registered';
        $response = new Response(200, [], json_encode(['Code' => $code, 'OrderID' => 'order', 'Link' => $link]));
        $container = $this->responseContainer([$response], function ($request) use ($options) {
            $this->assertSame('POST', $request->getMethod());
            $this->assertSame('https://api.uniteller.ru/simple/register', (string)$request->getUri());
            $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
            parse_str((string)$request->getBody(), $fields);
            $date = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $fields['CurrentDate'], new \DateTimeZone('+03:00'));
            $this->assertLessThan(5, abs(time() - $date->getTimestamp()));
            $signed = ['order', 'shop', '001:02', $fields['CurrentDate'], '12.30', '300', 'password'];
            $signature = strtoupper(hash('sha256', implode('&', array_map(static function ($value) {
                return hash('sha256', $value);
            }, $signed))));
            $expected = [
                'OrderID' => 'order', 'UPID' => 'shop', 'OrderLifeTime' => '001:02',
                'CurrentDate' => $fields['CurrentDate'], 'Subtotal_P' => '12.30', 'Lifetime' => '300',
                'Signature' => $signature, 'URL_RETURN' => 'https://shop.example/return',
            ] + $options;
            $this->assertEquals($expected, $fields);
        });
        $httpFactory = new HttpFactory();
        $sdk = (new Uniteller())->withHttpTransport($container->get(ClientInterface::class), $httpFactory, $httpFactory);
        $formBuilder = $sdk->payment()
            ->setShopId('shop')->setOrderId('form-order')->setPassword('password')->setSubtotal('12.30')
            ->setUrlReturn('https://shop.example/return');
        $original = $formBuilder->process()->getUrl();
        $builder = $sdk->{$operation}()
            ->setShopId('shop')->setOrderId('order')->setPassword('password')->setSubtotal('12.30')
            ->setUrlReturn('https://shop.example/return')->setOrderLifetime(3720)->setLifetime(300);
        $result = $builder->process();
        $this->assertInstanceOf(PaymentRegistrationResult::class, $result);
        $this->assertInstanceOf(PaymentLink::class, $result);
        $this->assertSame($link, $result->getUrl());
        $this->assertSame('order', $result->getOrderId());
        $this->assertSame($code, $result->getCode());
        $this->assertSame($code === '04', $result->isAlreadyRegistered());
        $this->assertNull($result->getNote());
        $this->assertSame($original, $formBuilder->process()->getUrl());
    }

    public function regularOperations(): array
    {
        return [
            ['00', 'paymentRegistration', []],
            ['04', 'preAuthPaymentRegistration', ['Preauth' => '1']],
            ['00', 'preAuthPaymentRegistration', ['Preauth' => '1']],
            ['00', 'recurrentStartPaymentRegistration', ['IsRecurrentStart' => '1']],
            ['00', 'sbpPaymentRegistration', ['PaymentTypeLimits' => '{"13":[12.30,12.30]}']],
            ['00', 'sbpB2bPaymentRegistration', ['PaymentTypeLimits' => '{"16":[12.30,12.30]}']],
        ];
    }

    /** @dataProvider fiscalOperations */
    public function testFiscalRegistration(string $operation, bool $preauth, ?string $paymentType, array $options): void
    {
        $receipt = (new ParserReceiptFromBase64())->parse(base64_encode(json_encode($this->receiptData())))[0];
        $link = 'https://pay.example/fiscal';
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->once())->method('sendRequest')->willReturnCallback(
            function ($request) use ($preauth, $paymentType, $options, $receipt, $link) {
                $this->assertSame('POST', $request->getMethod());
                $this->assertSame('https://fpay.uniteller.ru/v2/api/register', (string)$request->getUri());
                parse_str((string)$request->getBody(), $actual);
                $signed = ['OrderID' => 'order', 'UPID' => 'shop', 'OrderLifeTime' => '', 'CurrentDate' => $actual['CurrentDate']];
                if ($preauth) {
                    $signed += ['Preauth' => '1', 'Subtotal' => '12.30'];
                } else {
                    $signed['Receipt'] = $receipt->toBase64();
                }
                $hashes = array_map(static function ($value) {
                    return hash('sha256', $value);
                }, array_merge(array_values($signed), ['password']));
                $expected = $signed + ['Signature' => strtoupper(hash('sha256', implode('&', $hashes)))];
                if ($paymentType !== null) {
                    $amount = $preauth ? '12.30' : $receipt->getTotal();
                    $expected['PaymentTypeLimits'] = sprintf('{"%s":[%s,%s]}', $paymentType, $amount, $amount);
                }
                $this->assertEquals($expected + $options, $actual);
                return new Response(200, [], json_encode(['Code' => '04', 'Link' => $link, 'OrderID' => 'order']));
            }
        );
        $sdk = (new Uniteller())->withHttpTransport($client, new HttpFactory(), new HttpFactory());
        $builder = $sdk->{$operation}()->setShopId('shop')->setPassword('password')->setOrderId('order');
        if ($preauth) {
            $builder->setSubtotal('12.30')->setCurrency('RUB')->setPaymentType($paymentType);
        } else {
            $builder->setReceipt($receipt);
        }
        $result = $builder->process();
        $this->assertSame($link, $result->getUrl());
        $this->assertSame('order', $result->getOrderId());
        $this->assertTrue($result->isAlreadyRegistered());
    }

    public function fiscalOperations(): array
    {
        return [
            ['fiscalPaymentRegistration', false, null, []],
            ['sbpFiscalPaymentRegistration', false, '13', []],
            ['sbpFiscalB2bPaymentRegistration', false, '16', []],
            ['fiscalPreAuthPaymentRegistration', true, null, []],
            ['fiscalPreAuthPaymentRegistration', true, '14', []],
            ['recurrentStartFiscalPaymentRegistration', false, null, ['IsRecurrentStart' => '1']],
        ];
    }

    /** @dataProvider generatedIds */
    public function testRegistrationReturnsIdAssignedByUniteller(string $operation, string $orderId): void
    {
        $link = 'https://pay.example/generated';
        $response = new Response(200, [], json_encode([
            'Code' => '00', 'Note' => 'Registered', 'OrderID' => $orderId, 'Link' => $link,
        ]));
        $container = $this->responseContainer([$response], function ($request) {
            parse_str((string)$request->getBody(), $fields);
            $this->assertSame('', $fields['OrderID']);
        });

        $sdk = (new Uniteller())->withHttpTransport($container->get(ClientInterface::class), new HttpFactory(), new HttpFactory());
        $builder = $sdk->{$operation}()->setShopId('shop')->setPassword('password');
        if ($operation === 'fiscalPaymentRegistration') {
            $builder->setReceipt((new ParserReceiptFromBase64())->parse(base64_encode(json_encode($this->receiptData())))[0]);
        } else {
            $builder->setSubtotal('12.30')->setUrlReturn('https://shop.example/return');
        }

        $result = $builder->process();
        $this->assertSame($orderId, $result->getOrderId());
        $this->assertSame($link, $result->getUrl());
        $this->assertSame('00', $result->getCode());
        $this->assertSame('Registered', $result->getNote());
        $this->assertFalse($result->isAlreadyRegistered());
    }

    public function generatedIds(): array
    {
        return [
            ['paymentRegistration', 'generated-order'],
            ['fiscalPaymentRegistration', '0'],
        ];
    }

    public function testRegistrationFailurePreservesCodeAndNoteOnHttpSuccess(): void
    {
        $response = new Response(200, [], '{"Code":"01","Note":"Wrong sales point"}');
        $builder = $this->responseContainer([$response])->get(PaymentRegistrationBuilder::class);
        try {
            $builder->setShopId('shop')->setPassword('password')->setSubtotal(12)
                ->setUrlReturn('https://shop.example/return')->process();
            $this->fail('Expected registration rejection');
        } catch (PaymentRegistrationException $exception) {
            $this->assertSame('01', $exception->getRegistrationCode());
            $this->assertSame('Wrong sales point', $exception->getNote());
            $this->assertSame(200, $exception->getResponse()->getStatusCode());
            $this->assertInstanceOf(OperationFailedException::class, $exception);
        }
    }

    public function testRegistrationRejectsLinkForAnotherOrder(): void
    {
        $response = new Response(200, [], '{"Code":"04","OrderID":"other","Link":"https://pay.example/other"}');
        $builder = $this->responseContainer([$response])->get(PaymentRegistrationBuilder::class);
        $this->expectException(InvalidResponseException::class);
        $builder->setShopId('shop')->setPassword('password')->setOrderId('requested')->setSubtotal(12)
            ->setUrlReturn('https://shop.example/return')->process();
    }

    public function testFiscalRegistrationRequiresReceipt(): void
    {
        $this->expectException(RequiredParameterException::class);
        $this->expectExceptionMessage('Receipt');
        (new Uniteller())->fiscalPaymentRegistration()->setShopId('shop')->setPassword('password')->setSubtotal(12)->process();
    }

    public function testFiscalPreauthRejectsForeignCurrency(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('RUB');
        (new Uniteller())->fiscalPreAuthPaymentRegistration()->setShopId('shop')->setPassword('password')
            ->setSubtotal(12)->setCurrency('USD')->process();
    }

    public function testFiscalRegistrationRejectsMismatchedReceiptTotal(): void
    {
        $receipt = (new ParserReceiptFromBase64())->parse(base64_encode(json_encode($this->receiptData())))[0];
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Receipt total');
        (new Uniteller())->fiscalPaymentRegistration()->setShopId('shop')->setPassword('password')
            ->setReceipt($receipt)->setSubtotal('9999999999.99')->process();
    }

    /** @dataProvider invalidResponses */
    public function testRegistrationErrors(string $body, string $exception): void
    {
        $container = $this->responseContainer([new Response(200, [], $body)], function ($request) {
            parse_str((string)$request->getBody(), $fields);
            $this->assertSame('', $fields['OrderID']);
            $this->assertSame('', $fields['Lifetime']);
            $this->assertSame('', $fields['OrderLifeTime']);
        });
        $this->expectException($exception);
        $container->get(PaymentRegistrationBuilder::class)
            ->setShopId('shop')->setPassword('password')->setSubtotal(12)
            ->setUrlReturn('https://shop.example/return')->process();
    }

    public function invalidResponses(): array
    {
        return [
            ['{"Code":"03","Note":"invalid order"}', OperationFailedException::class],
            ['{"Code":"01","Note":[]}', InvalidResponseException::class],
            [json_encode(['Code' => '00', 'OrderID' => str_repeat('Я', 65), 'Link' => 'https://pay.example/']), InvalidResponseException::class],
            [json_encode(['Code' => '01', 'Note' => str_repeat('Я', 1025)]), InvalidResponseException::class],
            [json_encode(['Code' => '00', 'OrderID' => 'order', 'Link' => 'https://pay.example/' . str_repeat('a', 500)]), InvalidResponseException::class],
            ['{"Code":"00","Link":""}', InvalidResponseException::class],
            ['{"Link":"https://pay.example/order"}', InvalidResponseException::class],
            ['{"Code":"00","Link":"https://pay.example/order"}', InvalidResponseException::class],
            ['{"Code":"04","OrderID":"","Link":"https://pay.example/order"}', InvalidResponseException::class],
            ['{"Code":"00","OrderID":[],"Link":"https://pay.example/order"}', InvalidResponseException::class],
            ['{"Code":"00","OrderID":"order","Note":[],"Link":"https://pay.example/order"}', InvalidResponseException::class],
            ['broken', InvalidResponseException::class],
        ];
    }
}
