<?php

namespace Tmconsulting\Uniteller\Tests\Receipt;

use Tmconsulting\Uniteller\Receipt\Cashier;
use Tmconsulting\Uniteller\Tests\TestCase;

/**
 * @coversDefaultClass \Tmconsulting\Uniteller\Receipt\Cashier
 */
class CashierTest extends TestCase
{
    public function testJsonSerializeWithNameAndInn()
    {
        $cashier = new Cashier('Иванов Иван Иванович', '0123456789');
        $expected = [
            'name' => 'Иванов Иван Иванович',
            'inn' => '0123456789',
        ];
        $this->assertSame($expected, $cashier->jsonSerialize());
        $this->assertJsonStringEqualsJsonString(json_encode($expected), json_encode($cashier));
    }

    public function testJsonSerializeWithOnlyName()
    {
        $cashier = new Cashier('Иванов Иван Иванович');
        $expected = [
            'name' => 'Иванов Иван Иванович',
        ];
        $this->assertSame($expected, $cashier->jsonSerialize());
    }

    public function testJsonSerializeWithOnlyInn()
    {
        $cashier = new Cashier(null, '0123456789');
        $expected = [
            'inn' => '0123456789',
        ];
        $this->assertSame($expected, $cashier->jsonSerialize());
    }

    public function testJsonSerializeWithNullValues()
    {
        $cashier = new Cashier();
        $this->assertSame([], $cashier->jsonSerialize());
    }
}
