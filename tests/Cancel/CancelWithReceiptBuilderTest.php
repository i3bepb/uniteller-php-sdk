<?php

namespace Tmconsulting\Uniteller\Tests\Cancel;

use Tmconsulting\Uniteller\Cancel\FiscalCancelBuilder;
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
use Tmconsulting\Uniteller\Signature\Signature;
use Tmconsulting\Uniteller\Tests\TestCase;

class CancelWithReceiptBuilderTest extends TestCase
{
    public function testFullCancellationSendsAndSignsReceiptWithoutSubtotal(): void
    {
        $item = new Item('Демонстрация', 1, 2, Unit::PIECE, 2, Vat::FIVE, Payattr::FULL_PAYMENT, Lineattr::SERVICE, null);
        $payment = new PaymentInfo(Kind::CARD, TypePaymentMethod::WITHOUT_ADDITIONAL, 2);
        $receipt = new Receipt(Taxmode::SIMPLIFIED_INCOME_MINUS_EXPENSES, [$item], [$payment], 2);

        $builder = (new FiscalCancelBuilder(new Signature()))
            ->setOrderId('order9')->setShopId('2134423')->setPassword('password')->setReceipt($receipt);
        $parameters = $builder->toArray();

        $this->assertNotEmpty(base64_decode($parameters['Receipt'], true));
        $this->assertSame([
            'OrderID' => 'order9',
            'UPID' => '2134423',
            'Receipt' => $builder->getReceipt(),
            'Signature' => strtoupper(hash('sha256', implode('&', [
                hash('sha256', 'order9'),
                hash('sha256', '2134423'),
                hash('sha256', $parameters['Receipt']),
                hash('sha256', 'password'),
            ]))),
        ], $parameters);
    }
}
