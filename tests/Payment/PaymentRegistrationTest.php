<?php

namespace Tmconsulting\Uniteller\Tests\Payment;

use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Client\ClientInterface;
use Tmconsulting\Uniteller\Exception\Configuration\ConfigurationException;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Exception\InvalidResponseException;
use Tmconsulting\Uniteller\Exception\OperationFailedException;
use Tmconsulting\Uniteller\Payment\PaymentBuilder;
use Tmconsulting\Uniteller\Request\ApiEndpoints;
use Tmconsulting\Uniteller\Request\ParserReceiptFromBase64;
use Tmconsulting\Uniteller\Tests\ResponseTestCase;
use Tmconsulting\Uniteller\Uniteller;

class PaymentRegistrationTest extends ResponseTestCase
{
    /** @dataProvider successfulCodes */
    public function testRegisterAndGenerateUrl(string $code): void
    {
        $link = 'https://pay.example/order/registered';
        $response = new Response(200, [], json_encode(['Code' => $code, 'OrderID' => 'order', 'Link' => $link]));
        $container = $this->responseContainer([$response], function ($request) {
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
                'Signature' => $signature, 'URL_RETURN' => 'https://shop.example/return', 'Preauth' => '1',
            ];
            $this->assertEquals($expected, $fields);
        });
        $builder = $container->get(PaymentBuilder::class)->setEndpoint(ApiEndpoints::PAYMENT)
            ->setShopId('shop')->setOrderId('order')->setPassword('password')->setSubtotal('12.30')
            ->setUrlReturn('https://shop.example/return')->setOrderLifetime(3720)->setLifetime(300)->setPreAuth(true);
        $original = $builder->generateUrl()->getUrl();
        $this->assertSame($link, $builder->process()->getUrl());
        $this->assertSame($original, $builder->generateUrl()->getUrl());
    }

    public function successfulCodes(): array
    {
        return [['00'], ['04']];
    }

    /** @dataProvider fiscalOperations */
    public function testFiscalRegistration(string $operation, bool $preauth, bool $sbp): void
    {
        $receipt = (new ParserReceiptFromBase64())->parse(base64_encode(json_encode($this->receiptData())))[0];
        $link = 'https://pay.example/fiscal';
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->once())->method('sendRequest')->willReturnCallback(
            function ($request) use ($preauth, $sbp, $receipt, $link) {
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
                if ($sbp) {
                    $expected['PaymentTypeLimits'] = sprintf('{"13":[%1$s,%1$s]}', $receipt->getTotal());
                }
                $this->assertEquals($expected, $actual);
                return new Response(200, [], json_encode(['Code' => '04', 'Link' => $link, 'OrderID' => 'order']));
            }
        );
        $sdk = (new Uniteller())->withHttpTransport($client, new HttpFactory(), new HttpFactory());
        $builder = $sdk->{$operation}()->setShopId('shop')->setPassword('password')->setOrderId('order');
        if ($preauth) {
            $builder->setSubtotal('12.30')->setCurrency('RUB');
        } else {
            $builder->setReceipt($receipt);
        }
        $this->assertSame($link, $builder->process()->getUrl());
    }

    public function fiscalOperations(): array
    {
        return [
            ['fiscalPayment', false, false],
            ['sbpFiscalPayment', false, true],
            ['fiscalPreAuthPayment', true, false],
            ['fiscalPreAuthPaymentWithAdvanceReceipt', true, false],
        ];
    }

    public function testFiscalRegistrationRequiresReceipt(): void
    {
        $this->expectException(RequiredParameterException::class);
        $this->expectExceptionMessage('Receipt');
        (new Uniteller())->fiscalPayment()->setShopId('shop')->setPassword('password')->setSubtotal(12)->process();
    }

    public function testFiscalPreauthRejectsForeignCurrency(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('RUB');
        (new Uniteller())->fiscalPreAuthPayment()->setShopId('shop')->setPassword('password')
            ->setSubtotal(12)->setCurrency('USD')->process();
    }

    public function testFiscalRegistrationRejectsMismatchedReceiptTotal(): void
    {
        $receipt = (new ParserReceiptFromBase64())->parse(base64_encode(json_encode($this->receiptData())))[0];
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Receipt total');
        (new Uniteller())->fiscalPayment()->setShopId('shop')->setPassword('password')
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
        $container->get(PaymentBuilder::class)->setEndpoint(ApiEndpoints::PAYMENT)
            ->setShopId('shop')->setPassword('password')->setSubtotal(12)
            ->setUrlReturn('https://shop.example/return')->process();
    }

    public function invalidResponses(): array
    {
        return [
            ['{"Code":"03","Note":"invalid order"}', OperationFailedException::class],
            ['{"Code":"00","Link":""}', InvalidResponseException::class],
            ['{"Link":"https://pay.example/order"}', InvalidResponseException::class],
            ['broken', InvalidResponseException::class],
        ];
    }
}
