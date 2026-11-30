<?php

namespace Tmconsulting\Uniteller\Tests\Confirm;

use Tmconsulting\Uniteller\Confirm\FiscalConfirmBuilder;
use Tmconsulting\Uniteller\Dependency\Container;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Parameter\Enum\UnitellerParameterName;
use Tmconsulting\Uniteller\Receipt\Enum\Kind;
use Tmconsulting\Uniteller\Receipt\Enum\Lineattr;
use Tmconsulting\Uniteller\Receipt\Enum\Payattr;
use Tmconsulting\Uniteller\Receipt\Enum\Taxmode;
use Tmconsulting\Uniteller\Receipt\Enum\TypePaymentMethod;
use Tmconsulting\Uniteller\Receipt\Enum\Unit;
use Tmconsulting\Uniteller\Receipt\Enum\Vat;
use Tmconsulting\Uniteller\Receipt\Item;
use Tmconsulting\Uniteller\Receipt\PaymentInfo;
use Tmconsulting\Uniteller\Receipt\Receipt;
use Tmconsulting\Uniteller\Request\RequestManager;
use Tmconsulting\Uniteller\Signature\Signature;
use Tmconsulting\Uniteller\Tests\TestCase;

/**
 * @coversDefaultClass \Tmconsulting\Uniteller\Confirm\FiscalConfirmBuilder
 */
class ReceiptedConfirmBuilderTest extends TestCase
{
    private $builder;

    protected function setUp(): void
    {
        $this->builder = new FiscalConfirmBuilder(new Signature());
    }

    public static function dataProviderGetOrderId(): array
    {
        return [
            ['504', '504', false],
            [1798257, 1798257, false],
            ['', null, true],
            ['abc', 'abc', false],
            [null, null, false],
        ];
    }

    /**
     * @param $set
     * @param $get
     * @param bool $exception
     *
     * @dataProvider dataProviderGetOrderId
     */
    public function testSetAndGetOrderId($set, $get, bool $exception)
    {
        if ($exception) {
            $this->expectException(NotValidParameterException::class);
            $this->expectExceptionMessage('Invalid OrderID:');
        }
        if ($set !== null) {
            $this->builder->setOrderId($set);
        }
        $this->assertSame($get, $this->builder->getOrderId());
    }

    public static function dataProviderGetReceipt(): array
    {
        $item = new Item('Демонстрация', 1, 2, Unit::PIECE, 2, Vat::FIVE, Payattr::FULL_PAYMENT, Lineattr::SERVICE, null);
        $payment = new PaymentInfo(Kind::CARD, TypePaymentMethod::WITHOUT_ADDITIONAL, 2);
        $receipt = new Receipt(
            Taxmode::SIMPLIFIED_INCOME_MINUS_EXPENSES,
            [$item],
            [$payment],
            2
        );
        return [
            [$receipt, $receipt->toBase64()],
        ];
    }

    /**
     * @param $set
     * @param $get
     *
     * @dataProvider dataProviderGetReceipt
     */
    public function testSetAndGetReceipt($set, $get)
    {
        if ($set !== null) {
            $this->builder->setReceipt($set);
        }
        $this->assertSame($get, $this->builder->getReceipt());
    }

    public function testPreparingRequestRequiresReceipt()
    {
        $this->builder->setShopId('shop')->setOrderId('order')->setPassword('secret')->setSubtotal('20.00');
        $this->expectException(RequiredParameterException::class);
        $this->expectExceptionMessage('Receipt');
        $this->builder->toArray();
    }

    public static function dataProviderGetSubtotal(): array
    {
        return [
            ['100', '100', false],
            [100, 100, false],
            ['100.50', '100.50', false],
            ['', null, true],
        ];
    }

    /**
     * @param $set
     * @param $get
     * @param bool $exception
     *
     * @dataProvider dataProviderGetSubtotal
     */
    public function testSetAndGetSubtotal($set, $get, bool $exception)
    {
        if ($exception) {
            $this->expectException(NotValidParameterException::class);
            $this->expectExceptionMessage('Invalid Subtotal:');
        }
        if ($set !== null) {
            $this->builder->setSubtotal($set);
        }
        $this->assertSame($get, $this->builder->getSubtotal());
    }

    /**
     * @covers \Tmconsulting\Uniteller\Confirm\FiscalConfirmBuilder::getSignature
     */
    public function testGetSignature()
    {
        $this->builder->setOrderId('order9')
            ->setShopId('2134423')
            ->setSubtotal(20)
            ->setPassword('password');
        $this->assertEquals(
            '29DE4E939628FF7E54CA7E815A4193B6',
            $this->builder->getSignature()
        );
    }

    /**
     * @covers \Tmconsulting\Uniteller\Confirm\FiscalConfirmBuilder::toArray
     */
    public function testToArray()
    {
        $shopId = '123';
        $orderId = 'order123';
        $subtotalP = '100.50';
        $password = 'password';
        $item = new Item('Демонстрация', 1, 2, Unit::PIECE, 2, Vat::FIVE, Payattr::FULL_PAYMENT, Lineattr::SERVICE, null);
        $payment = new PaymentInfo(Kind::CARD, TypePaymentMethod::WITHOUT_ADDITIONAL, 2);
        $receipt = new Receipt(
            Taxmode::SIMPLIFIED_INCOME_MINUS_EXPENSES,
            [$item],
            [$payment],
            2
        );

        $this->builder
            ->setPassword($password)
            ->setShopId($shopId)
            ->setOrderId($orderId)
            ->setSubtotal($subtotalP)
            ->setReceipt($receipt);

        $expectedArray = [
            UnitellerParameterName::SHOPID            => $shopId,
            UnitellerParameterName::ORDER_ID          => $orderId,
            UnitellerParameterName::SUBTOTAL          => $subtotalP,
            UnitellerParameterName::SIGNATURE         => $this->builder->getSignature(),
            UnitellerParameterName::RECEIPT           => $receipt->toBase64(),
            UnitellerParameterName::RECEIPT_SIGNATURE => $this->builder->getReceiptSignature(),
        ];

        $this->assertEquals($expectedArray, $this->builder->toArray());
    }

    /**
     * @covers \Tmconsulting\Uniteller\Confirm\FiscalConfirmBuilder::process
     *
     * @throws \Throwable
     */
    public function testProcess()
    {
        $decoded = new \Tmconsulting\Uniteller\Request\DecodedResponse(
            ['Result' => '0'],
            new \GuzzleHttp\Psr7\Request('POST', $this->builder->getEndpoint()),
            new \GuzzleHttp\Psr7\Response(200)
        );
        $requestManager = $this->createMock(RequestManager::class);
        $requestManager->expects($this->once())->method('executeRequest')->with($this->builder)->willReturn($decoded);
        $this->builder->setContainer(new Container([RequestManager::class => $requestManager]));
        $result = $this->builder->process();
        $this->assertInstanceOf(\Tmconsulting\Uniteller\Confirm\FiscalConfirmResult::class, $result);
        $this->assertTrue($result->isSuccess());
    }
}
