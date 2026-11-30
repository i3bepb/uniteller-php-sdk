<?php

namespace Tmconsulting\Uniteller\Tests\Confirm;

use Tmconsulting\Uniteller\Confirm\ConfirmBuilder;
use Tmconsulting\Uniteller\Dependency\Container;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Parameter\Enum\Currency;
use Tmconsulting\Uniteller\Parameter\Enum\SFields;
use Tmconsulting\Uniteller\Parameter\Enum\Language;
use Tmconsulting\Uniteller\Parameter\Enum\UnitellerParameterName;
use Tmconsulting\Uniteller\Request\RequestManager;
use Tmconsulting\Uniteller\Signature\Signature;
use Tmconsulting\Uniteller\Tests\TestCase;

/**
 * @coversDefaultClass \Tmconsulting\Uniteller\Confirm\ConfirmBuilder
 */
class ConfirmBuilderTest extends TestCase
{
    private $builder;

    protected function setUp(): void
    {
        $this->builder = new ConfirmBuilder(new Signature());
    }

    public static function dataProviderGetBillNumber(): array
    {
        return [
            ['000000100500', '000000100500', false],
            [100500, 100500, false],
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
        $password = 'password';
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
            ->setFormat('csv')
            ->setSFields($fields);

        $expectedArray = [
            UnitellerParameterName::BILLNUMBER => $billNumber,
            UnitellerParameterName::SHOP_ID    => $shopId,
            UnitellerParameterName::LOGIN      => $login,
            UnitellerParameterName::PASSWORD   => $password,
            UnitellerParameterName::SUBTOTAL_P => $subtotalP,
            UnitellerParameterName::CURRENCY   => $currency,
            UnitellerParameterName::LANGUAGE   => $language,
            UnitellerParameterName::FORMAT     => 1,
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
