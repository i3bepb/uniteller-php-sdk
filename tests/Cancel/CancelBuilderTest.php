<?php

namespace Tmconsulting\Uniteller\Tests\Cancel;

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Tmconsulting\Uniteller\Cancel\CancelBuilder;
use Tmconsulting\Uniteller\Exception\AuthenticationException;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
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

    public function testPartialCancellationByOrderIdSendsSignedXmlRequest(): void
    {
        $body = '<unitellerresult firstcode="" secondcode="" count="1">'
            . '<orders><order><ordernumber>order9</ordernumber><billnumber>000123456789</billnumber>'
            . '<status>partly canceled</status></order></orders>'
            . '</unitellerresult>';
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->once())->method('sendRequest')->willReturnCallback(function ($request) use ($body) {
            $this->assertSame('POST', $request->getMethod());
            $this->assertSame(ApiEndpoints::CANCEL, (string)$request->getUri());
            $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
            parse_str((string)$request->getBody(), $parameters);
            $this->assertSame([
                'OrderID' => 'order9',
                'Shop_ID' => '2134423',
                'Subtotal_P' => '20.05',
                'Format' => '3',
                'Currency' => 'RUB',
                'RVRReason' => '2',
                'Language' => 'en',
                'S_FIELDS' => 'BillNumber;OrderNumber;Status',
                'Signature' => $this->signature([
                    'order9', '2134423', '20.05', '3', 'RUB', '2', 'en', 'BillNumber;OrderNumber;Status', 'password',
                ]),
            ], $parameters);

            return new Response(200, [], $body);
        });
        $httpFactory = new HttpFactory();
        $builder = (new Uniteller())->withHttpTransport($client, $httpFactory, $httpFactory)->cancel()
            ->setOrderId('order9')->setShopId('2134423')->setPassword('password')->setSubtotal('20.05')
            ->setFormat(Format::XML)->setCurrency(Currency::RUB)->setRVRReason(RVRReason::CARDHOLDER)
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
    public function testProviderErrorsAreRaisedWithHttpContext(string $format, string $body): void
    {
        $response = new Response(200, [], $body);
        $builder = $this->responseContainer([$response])->get(CancelBuilder::class)
            ->setOrderId('order9')->setShopId('2134423')->setPassword('password')->setFormat($format);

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
            [Format::CSV, "ErrorCode;ErrorMessage\n1;Authentication error"],
            [Format::XML, '<unitellerresult firstcode="1" secondcode="Authentication error" count="0"/>'],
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
