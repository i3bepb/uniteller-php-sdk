<?php

namespace Tmconsulting\Uniteller\Tests\Receipt;

use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Receipt\Enum\Lineattr;
use Tmconsulting\Uniteller\Receipt\Enum\Payattr;
use Tmconsulting\Uniteller\Receipt\Enum\Vat;
use Tmconsulting\Uniteller\Receipt\Item;
use Tmconsulting\Uniteller\Receipt\Item\Agent;
use Tmconsulting\Uniteller\Receipt\Item\Product;
use Tmconsulting\Uniteller\Receipt\Item\QtyPart;
use Tmconsulting\Uniteller\Tests\TestCase;

/**
 * @coversDefaultClass \Tmconsulting\Uniteller\Receipt\Item
 */
class ItemTest extends TestCase
{
    public function testCreateItem()
    {
        $product = $this->createMock(Product::class);
        $agent = $this->createMock(Agent::class);
        $qtypart = $this->createMock(QtyPart::class);

        $item = new Item(
            'Test Product',
            '100.00',
            2,
            0,
            '200.00',
            Vat::FIVE,
            Payattr::ADVANCE_PAYMENT,
            Lineattr::PRODUCT,
            $product,
            $agent,
            $qtypart
        );

        $data = $item->jsonSerialize();
        $this->assertSame([
            'name' => 'Test Product',
            'price' => '100.00',
            'qty' => 2,
            'unit' => 0,
            'sum' => '200.00',
            'vat' => Vat::FIVE,
            'payattr' => Payattr::ADVANCE_PAYMENT,
            'lineattr' => Lineattr::PRODUCT,
            'qtypart' => $qtypart,
            'product' => $product,
            'agent' => $agent,
        ], $data);
    }

    public function testInvalidQty()
    {
        $this->expectException(NotValidParameterException::class);

        new Item(
            'Valid',
            10,
            0,
            0,
            10,
            Vat::NO_VAT,
            Payattr::ADVANCE_PAYMENT,
            Lineattr::PRODUCT
        );
    }

    public function testInvalidPayattr()
    {
        $this->expectException(NotValidParameterException::class);

        new Item(
            'Valid',
            10,
            1,
            0,
            10,
            Vat::NO_VAT,
            999,
            Lineattr::PRODUCT
        );
    }

    public function testInvalidLineattr()
    {
        $this->expectException(NotValidParameterException::class);

        new Item(
            'Valid',
            10,
            1,
            0,
            10,
            Vat::NO_VAT,
            Payattr::ADVANCE_PAYMENT,
            999
        );
    }
}
