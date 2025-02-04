<?php

namespace Tmconsulting\Uniteller\Tests\Parameter;

use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Parameter\Enum\CanonicalParameterName;
use Tmconsulting\Uniteller\Parameter\Enum\UnitellerParameterName;
use Tmconsulting\Uniteller\Parameter\ReceiptParameter;
use Tmconsulting\Uniteller\Receipt\Receipt;
use Tmconsulting\Uniteller\Uniteller;
use Tmconsulting\Uniteller\Tests\TestCase;

class ReceiptParameterTest extends TestCase
{
    public function testLastValidBase64LengthIsAccepted(): void
    {
        $parameter = new ReceiptParameter(CanonicalParameterName::RECEIPT, UnitellerParameterName::RECEIPT);
        $receipt = $this->createMock(Receipt::class);
        $encoded = str_repeat('A', 29996);
        $receipt->method('toBase64')->willReturn($encoded);
        $parameter->setValue($receipt);

        $this->assertSame($encoded, $parameter->getValue());
    }

    /** @dataProvider fiscalOperations */
    public function testFiscalBuildersRejectOversizedReceiptsBeforeSending(string $operation): void
    {
        $receipt = $this->sampleReceipt('10.05', ['data' => str_repeat('x', 23000)]);
        $builder = (new Uniteller())->{$operation}()
            ->setShopId('shop')->setPassword('secret')->setOrderId('order')->setSubtotal('10.05')
            ->setReceipt($receipt);
        if ($operation === 'fiscalPayment') {
            $builder->setUrlReturn('https://merchant.test/return');
        }

        $this->expectException(NotValidParameterException::class);
        $this->expectExceptionMessage('29999');
        $builder->toArray();
    }

    public function fiscalOperations(): array
    {
        return [['fiscalPayment'], ['fiscalPaymentRegistration'], ['fiscalConfirm'], ['fiscalCancel']];
    }

    public function testValidatesFinalReceiptEvenWhenItChangesAfterBeingSet(): void
    {
        $parameter = new ReceiptParameter(CanonicalParameterName::RECEIPT, UnitellerParameterName::RECEIPT);
        $receipt = $this->createMock(Receipt::class);
        $receipt->method('toBase64')->willReturnOnConsecutiveCalls(str_repeat('A', 29996), str_repeat('A', 30000));
        $parameter->setValue($receipt);

        $this->assertSame(29996, strlen($parameter->getValue()));
        $this->expectException(NotValidParameterException::class);
        $this->expectExceptionMessage('29999');
        $parameter->getValue();
    }
}
