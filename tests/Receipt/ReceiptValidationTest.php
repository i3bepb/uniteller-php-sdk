<?php

namespace Tmconsulting\Uniteller\Tests\Receipt;

use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Receipt\Enum\Kind;
use Tmconsulting\Uniteller\Receipt\Enum\Taxmode;
use Tmconsulting\Uniteller\Receipt\Enum\TypePaymentMethod;
use Tmconsulting\Uniteller\Receipt\PaymentInfo;
use Tmconsulting\Uniteller\Receipt\Receipt;
use Tmconsulting\Uniteller\Receipt\ReceiptValidator;
use Tmconsulting\Uniteller\Tests\TestCase;
use Tmconsulting\Uniteller\Uniteller;

class ReceiptValidationTest extends TestCase
{
    public function testMixedPaymentUsesOnlyElectronicAmountForSubtotal(): void
    {
        $receipt = new Receipt(
            Taxmode::SIMPLIFIED_INCOME,
            array_merge($this->sampleReceipt('0.10')->getLines(), $this->sampleReceipt('0.20')->getLines()),
            [
                new PaymentInfo(Kind::CARD, TypePaymentMethod::WITHOUT_ADDITIONAL, '0.1'),
                new PaymentInfo(Kind::ADDITIONAL, TypePaymentMethod::BONUS, '0.20'),
            ],
            '0.30'
        );
        $builder = (new Uniteller())->fiscalConfirm()->setShopId('shop-123')->setPassword('secret')
            ->setOrderId('order')->setReceipt($receipt);
        $this->assertSame('0.10', $builder->setSubtotal('0.10')->toArray()['Subtotal']);
        $this->expectException(NotValidParameterException::class);
        $builder->setSubtotal('0.30')->toArray();
    }

    public function testZeroElectronicPaymentOnFiscalForm(): void
    {
        $receipt = new Receipt(
            Taxmode::SIMPLIFIED_INCOME,
            $this->sampleReceipt('15')->getLines(),
            [new PaymentInfo(Kind::ADDITIONAL, TypePaymentMethod::GIFT_CARD, '15')],
            '15.00'
        );
        $builder = (new Uniteller())->fiscalPayment()->setShopId('shop')->setPassword('secret')
            ->setOrderId('order')->setSubtotal(0)->setReceipt($receipt)->setUrlReturn('https://shop.test/return');
        $this->assertSame(0, $builder->toArray()['Subtotal_P']);
        $this->expectException(NotValidParameterException::class);
        $builder->setReceipt($this->sampleReceipt('15'))->toArray();
    }

    public function testLargeAmountsAreComparedToTheLastDigit(): void
    {
        $large = $this->sampleReceipt('99999999999999999999.99');
        $small = $this->sampleReceipt('0.01');
        $receipt = new Receipt(
            Taxmode::SIMPLIFIED_INCOME,
            array_merge($large->getLines(), $small->getLines()),
            array_merge($large->getPayments(), $small->getPayments()),
            '100000000000000000000.00'
        );
        ReceiptValidator::validate($receipt, '100000000000000000000');
        $this->expectException(NotValidParameterException::class);
        ReceiptValidator::validate($receipt, '100000000000000000000.01');
    }

    /** @dataProvider invalidAmounts */
    public function testInvalidReceiptIsRejectedBeforeSending(string $sum, string $amount, int $kind, int $type): void
    {
        $receipt = new Receipt(
            Taxmode::SIMPLIFIED_INCOME,
            $this->sampleReceipt($sum)->getLines(),
            [new PaymentInfo($kind, $type, $amount)],
            '10'
        );
        $this->expectException(NotValidParameterException::class);
        (new Uniteller())->fiscalPaymentRegistration()->setShopId('shop')->setPassword('secret')
            ->setReceipt($receipt)->toArray();
    }

    public function invalidAmounts(): array
    {
        return [
            ['10.01', '10', 1, 0],
            ['10', '9.99', 1, 0],
            ['10.000', '10', 1, 0],
            ['10', '1e1', 1, 0],
            ['10', '10', 4, 0],
            ['10', '10', 4, 17],
            ['10', '10', 1, 1],
            ['10', '10', 5, 0],
        ];
    }

    public function testMissingLinesInFullRefund(): void
    {
        $this->expectException(NotValidParameterException::class);
        (new Uniteller())->fiscalCancel()->setShopId('shop')->setOrderId('order')->setPassword('secret')
            ->setReceipt(new Receipt(Taxmode::SIMPLIFIED_INCOME, [], [], '10'))->toArray();
    }

    /** @dataProvider invalidReceiptOptions */
    public function testReceiptOptionsAreChecked(?int $internet, ?int $zone, ?string $extra): void
    {
        $valid = $this->sampleReceipt('10');
        $receipt = new Receipt(
            Taxmode::SIMPLIFIED_INCOME, $valid->getLines(), $valid->getPayments(), '10',
            null, null, null, null, $internet, $zone, $extra
        );
        $this->expectException(NotValidParameterException::class);
        ReceiptValidator::validate($receipt);
    }

    public function invalidReceiptOptions(): array
    {
        return [
            [1, null, null],
            [2, null, null],
            [null, 0, null],
            [null, 12, null],
            [null, null, str_repeat('Я', 17)],
        ];
    }

    /** @dataProvider paymentOperations */
    public function testExplicitLimitsMustStillMatchAfterAmountChanges(string $operation): void
    {
        $builder = (new Uniteller())->$operation()->setShopId('shop')->setPassword('secret')
            ->setOrderId('order')->setUrlReturn('https://shop.test/return')
            ->setPaymentTypeLimits([13 => ['10.00', 10]])->setSubtotal('10.0');
        $this->assertSame('{"13":[10.00,10]}', $builder->toArray()['PaymentTypeLimits']);
        $this->expectException(NotValidParameterException::class);
        $builder->setSubtotal('10.01')->toArray();
    }

    public function paymentOperations(): array
    {
        return [['payment'], ['paymentRegistration']];
    }
}
