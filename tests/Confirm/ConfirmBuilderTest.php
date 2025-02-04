<?php

namespace Tmconsulting\Uniteller\Tests\Confirm;

use GuzzleHttp\Psr7\Response;
use Tmconsulting\Uniteller\Confirm\ConfirmBuilder;
use Tmconsulting\Uniteller\Dependency\Container;
use Tmconsulting\Uniteller\Exception\ErrorException;
use Tmconsulting\Uniteller\Exception\InvalidResponseException;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Parameter\Enum\Currency;
use Tmconsulting\Uniteller\Parameter\Enum\SFields;
use Tmconsulting\Uniteller\Parameter\Enum\Language;
use Tmconsulting\Uniteller\Parameter\Enum\UnitellerParameterName;
use Tmconsulting\Uniteller\Request\RequestManager;
use Tmconsulting\Uniteller\Signature\Signature;
use Tmconsulting\Uniteller\Tests\ResponseTestCase;

/**
 * @coversDefaultClass \Tmconsulting\Uniteller\Confirm\ConfirmBuilder
 */
class ConfirmBuilderTest extends ResponseTestCase
{
    private $builder;

    protected function setUp(): void
    {
        $this->builder = new ConfirmBuilder(new Signature());
    }

    private function confirmation(Container $container): ConfirmBuilder
    {
        return $container->get(ConfirmBuilder::class)
            ->setLogin(str_repeat('l', 64))->setPassword(str_repeat('p', 80))
            ->setShopId(str_repeat('s', 64))->setBillNumber('000000100500');
    }

    /** @dataProvider requiredFields */
    public function testMissingFieldPreventsRequest(string $setter, string $field): void
    {
        $builder = $this->confirmation($this->responseContainer([]));
        $this->expectException(RequiredParameterException::class);
        $this->expectExceptionMessage($field);
        $builder->$setter(null)->process();
    }

    public function requiredFields(): array
    {
        return [
            ['setLogin', 'Login'],
            ['setPassword', 'Password'],
            ['setShopId', 'Shop_ID'],
            ['setBillNumber', 'Billnumber'],
        ];
    }

    /** @dataProvider invalidFields */
    public function testInvalidFieldPreventsRequest(string $setter, $value, string $field): void
    {
        $builder = $this->confirmation($this->responseContainer([]));
        $this->expectException(NotValidParameterException::class);
        $this->expectExceptionMessage($field);
        $builder->$setter($value)->process();
    }

    public function invalidFields(): array
    {
        return [
            ['setLogin', str_repeat('l', 65), 'Login'],
            ['setShopId', str_repeat('s', 65), 'Shop_ID'],
            ['setPassword', str_repeat('p', 79), 'Password'],
            ['setPassword', str_repeat('p', 81), 'Password'],
            ['setBillNumber', '12345678901X', 'Billnumber'],
            ['setSubtotal', '0.00', 'Subtotal_P'],
            ['setSubtotal', '-1', 'Subtotal_P'],
            ['setSubtotal', '1.001', 'Subtotal_P'],
            ['setSubtotal', 1.5, 'Subtotal_P'],
        ];
    }

    public function testFullConfirmationUsesRrnAndOmitsAmountAndCurrency(): void
    {
        $response = new Response(200, [], "OrderNumber;BillNumber;Status;need_confirm\norder1;000000100500;authorized;0");
        $container = $this->responseContainer([$response], function ($request) {
            $this->assertSame('POST', $request->getMethod());
            $this->assertSame('https://wpay.uniteller.ru/confirm/', (string)$request->getUri());
            parse_str((string)$request->getBody(), $fields);
            $this->assertSame([
                'Login' => str_repeat('l', 64),
                'Password' => str_repeat('p', 80),
                'Billnumber' => '000000100500',
                'Shop_ID' => str_repeat('s', 64),
            ], $fields);
        });
        $orders = $this->confirmation($container)->process();
        $this->assertCount(1, $orders);
        $this->assertSame('000000100500', $orders[0]->getBillNumber());
        $this->assertSame('authorized', $orders[0]->getStatus());
        $this->assertSame(0, $orders[0]->getNeedConfirm());
    }

    /** @dataProvider confirmationErrors */
    public function testConfirmationErrorsKeepUnitellerCodeAndResponse(string $body, int $code): void
    {
        $response = new Response(200, [], $body);
        $builder = $this->confirmation($this->responseContainer([$response]));
        try {
            $builder->process();
            $this->fail('Expected Uniteller confirmation error');
        } catch (ErrorException $error) {
            $this->assertSame($code, $error->getErrorCode());
            $this->assertSame($response, $error->getResponse());
        }
    }

    public function confirmationErrors(): array
    {
        return [
            ["ErrorCode;ErrorMessage\n18;Authorization confirm is not allowed", 18],
            ["firstcode;secondcode\n19;Authorization confirm is too late", 19],
            ['ERROR: Authorization confirm is too late', 19],
            ['ERROR: Bill not found', 4],
        ];
    }

    public function testMalformedConfirmationErrorCodeIsRejected(): void
    {
        $response = new Response(200, [], "firstcode;secondcode\nbad;Bill not found");
        $this->expectException(InvalidResponseException::class);
        $this->confirmation($this->responseContainer([$response]))->process();
    }

    public static function dataProviderGetBillNumber(): array
    {
        return [
            ['000000100500', '000000100500', false],
            [123456789012, 123456789012, false],
            [100500, null, true],
            ['12345678901', null, true],
            ['1234567890123', null, true],
            ['12345678901a', null, true],
            ["123456789012\n", null, true],
            [123456789012.0, null, true],
            [[], null, true],
            ['', null, true],
            [null, null, false],
        ];
    }

    /**
     * @param $set
     * @param $get
     * @param bool $exception Должно ли сработать исключение.
     *
     * @dataProvider dataProviderGetBillNumber
     */
    public function testSetAndGetBillNumber($set, $get, bool $exception)
    {
        if ($exception) {
            $this->expectException(NotValidParameterException::class);
            $this->expectExceptionMessage('Invalid Billnumber:');
        }
        if ($set !== null) {
            $this->builder->setBillNumber($set);
        }
        $this->assertSame($get, $this->builder->getBillNumber());
    }

    public static function dataProviderGetSubtotal(): array
    {
        return [
            ['100', '100'],
            [100, 100],
            ['100.50', '100.50'],
            [null, null],
        ];
    }

    /**
     * @param $set
     * @param $get
     *
     * @dataProvider dataProviderGetSubtotal
     */
    public function testSetAndGetSubtotal($set, $get)
    {
        if ($set !== null) {
            $this->builder->setSubtotal($set);
        }
        $this->assertSame($get, $this->builder->getSubtotal());
    }

    public static function dataProviderGetCurrency(): array
    {
        return [
            [null, null, false],
            ['dollar', null, true],
            [Currency::RUB, Currency::RUB, false],
            [Currency::USD, Currency::USD, false],
            [Currency::AZN, Currency::AZN, false],
            [Currency::EUR, Currency::EUR, false],
            [Currency::KGS, Currency::KGS, false],
            [Currency::KZT, Currency::KZT, false],
            [Currency::UAH, Currency::UAH, false],
        ];
    }

    /**
     * @param $set
     * @param $get
     * @param bool $exception Должно ли сработать исключение.
     *
     * @dataProvider dataProviderGetCurrency
     */
    public function testSetAndGetCurrency($set, $get, bool $exception)
    {
        if ($exception) {
            $this->expectException(NotValidParameterException::class);
        }
        if ($set !== null) {
            $this->builder->setCurrency($set);
        }
        $this->assertSame($get, $this->builder->getCurrency());
    }

    public static function dataProviderGetLanguage(): array
    {
        return [
            [null, null, false],
            ['kzn', null, true],
            [Language::RU, Language::RU, false],
            [Language::EN, Language::EN, false],
        ];
    }

    /**
     * @dataProvider dataProviderGetLanguage
     */
    public function testSetAndGetLanguage($set, $get, bool $exception)
    {
        if ($exception) {
            $this->expectException(NotValidParameterException::class);
        }
        if ($set !== null) {
            $this->builder->setLanguage($set);
        }
        $this->assertSame($get, $this->builder->getLanguage());
    }

    public function testSetAndGetFields()
    {
        $fields = [SFields::ORDER_NUMBER, SFields::STATUS];
        $this->builder->setSFields($fields);
        $this->assertEquals(implode(';', $fields), $this->builder->getSFields());
    }

    /**
     * @covers \Tmconsulting\Uniteller\Confirm\ConfirmBuilder::toArray
     */
    public function testToArray()
    {
        $billNumber = 123456789012;
        $login = 'user';
        $shopId = 'order9';
        $password = str_repeat('p', 80);
        $subtotalP = '100.50';
        $currency = Currency::USD;
        $language = Language::EN;
        $fields = [SFields::ORDER_NUMBER, SFields::STATUS];

        $this->builder
            ->setBillNumber($billNumber)
            ->setLogin($login)
            ->setShopId($shopId)
            ->setPassword($password)
            ->setSubtotal($subtotalP)
            ->setCurrency($currency)
            ->setLanguage($language)
            ->setSFields($fields);

        $expectedArray = [
            UnitellerParameterName::BILLNUMBER => $billNumber,
            UnitellerParameterName::SHOP_ID    => $shopId,
            UnitellerParameterName::LOGIN      => $login,
            UnitellerParameterName::PASSWORD   => $password,
            UnitellerParameterName::SUBTOTAL_P => $subtotalP,
            UnitellerParameterName::CURRENCY   => $currency,
            UnitellerParameterName::LANGUAGE   => $language,
            UnitellerParameterName::S_FIELDS   => implode(';', $fields),
        ];

        $this->assertEquals($expectedArray, $this->builder->toArray());
    }

    /**
     * @covers \Tmconsulting\Uniteller\Confirm\ConfirmBuilder::process
     *
     * @throws \Throwable
     */
    public function testProcess()
    {
        $decoded = new \Tmconsulting\Uniteller\Request\DecodedResponse(
            [['OrderNumber' => '123']],
            new \GuzzleHttp\Psr7\Request('POST', $this->builder->getEndpoint()),
            new \GuzzleHttp\Psr7\Response(200)
        );
        $requestManager = $this->createMock(RequestManager::class);
        $requestManager->expects($this->once())->method('executeRequest')->with($this->builder)->willReturn($decoded);
        $this->builder->setContainer(new Container([RequestManager::class => $requestManager]));
        $result = $this->builder->process();
        $this->assertInstanceOf(\Tmconsulting\Uniteller\Order\Order::class, $result[0]);
        $this->assertSame('123', $result[0]->getOrderNumber());
    }
}
