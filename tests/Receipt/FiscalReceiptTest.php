<?php

namespace Tmconsulting\Uniteller\Tests\Receipt;

use Tmconsulting\Uniteller\Receipt\Enum\Kind;
use Tmconsulting\Uniteller\Receipt\Enum\Lineattr;
use Tmconsulting\Uniteller\Receipt\Enum\Payattr;
use Tmconsulting\Uniteller\Receipt\Enum\Taxmode;
use Tmconsulting\Uniteller\Receipt\Enum\TypePaymentMethod;
use Tmconsulting\Uniteller\Receipt\Enum\Unit;
use Tmconsulting\Uniteller\Receipt\Enum\Vat;
use Tmconsulting\Uniteller\Receipt\Fiscal;
use Tmconsulting\Uniteller\Receipt\Fiscal\Company;
use Tmconsulting\Uniteller\Receipt\Fiscal\ElectronicCashRegister;
use Tmconsulting\Uniteller\Receipt\Fiscal\FiscalDataOperator;
use Tmconsulting\Uniteller\Receipt\Fiscal\Register;
use Tmconsulting\Uniteller\Receipt\FiscalReceipt;
use Tmconsulting\Uniteller\Receipt\Item;
use Tmconsulting\Uniteller\Receipt\PaymentInfo;
use Tmconsulting\Uniteller\Tests\TestCase;

class FiscalReceiptTest extends TestCase
{
    public function testSerializesUserRequisiteAsAnObject(): void
    {
        $requisite = ['ИНН' => '0123456789', 'КПП' => '987654321'];
        $data = json_decode($this->receipt($requisite)->toJson(), true);

        $this->assertSame($requisite, $data['userrequisite']);
    }

    public function testOmitsAbsentUserRequisite(): void
    {
        $this->assertArrayNotHasKey('userrequisite', json_decode($this->receipt()->toJson(), true));
    }

    public function testBase64ContainsTheFiscalReceiptWithExactAmounts(): void
    {
        $receipt = $this->receipt();
        $json = base64_decode($receipt->toBase64(), true);
        $this->assertSame($receipt->toJson(), $json);

        $data = json_decode($json, true);
        $this->assertSame(1, $data['taxmode']);
        $this->assertSame('50.00', $data['total']);
        $this->assertSame('50.00', $data['lines'][0]['price']);
        $this->assertSame('50.00', $data['payments'][0]['amount']);
        $this->assertSame('receipt-123', $data['fiscal']['id']);
        $this->assertSame('0123456789', $data['fiscal']['company']['inn']);
    }

    private function receipt(?array $requisite = null): FiscalReceipt
    {
        $fiscal = new Fiscal(
            'receipt-123',
            '2025-04-01T12:00:00',
            1,
            new ElectronicCashRegister('100', '200', '300'),
            new Company('Merchant', '0123456789'),
            new FiscalDataOperator('Operator', '9876543210', 'https://operator.test'),
            new Register('1', '2', '3', '2025-04-01T12:00:00', '4', '2025-04-01T12:00:00', '5')
        );

        return new FiscalReceipt(
            [],
            $fiscal,
            Taxmode::SIMPLIFIED_INCOME,
            [new Item('Товар', '50.00', 1, Unit::PIECE, '50.00', Vat::NO_VAT, Payattr::FULL_PAYMENT, Lineattr::PRODUCT)],
            [new PaymentInfo(Kind::CARD, TypePaymentMethod::WITHOUT_ADDITIONAL, '50.00')],
            '50.00',
            null, // senderEmail
            null, // optional
            null, // customer
            null, // cashier
            null, // internet
            null, // timezone
            null, // additionalRequisite
            null, // params
            $requisite
        );
    }
}
