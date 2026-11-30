<?php

namespace Tmconsulting\Uniteller\Tests\Parameter;

use PHPUnit\Framework\TestCase;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Parameter\AmountParameter;

class AmountParameterTest extends TestCase
{
    /**
     * @return array
     */
    public function validAmountProvider(): array
    {
        return [
            'integer as string'  => ['10'],
            'integer as int'     => [10],
            'one decimal place'  => ['10.5'],
            'two decimal places' => ['10.50'],
            'less than one'      => ['0.50'],
            'small amount'       => ['0.01'],
            'large integer'      => ['999999'],
            'large decimal'      => ['999999.99'],
        ];
    }

    /**
     * @dataProvider validAmountProvider
     *
     * @param mixed $amount
     *
     * @return void
     */
    public function testAcceptsValidAmountsWithoutChangingPrecision($amount): void
    {
        $parameter = new AmountParameter('Subtotal', 'Subtotal_P');
        $parameter->setValue($amount);

        $this->assertSame($amount, $parameter->getValue());
    }

    /**
     * @return array
     */
    public function invalidAmountProvider(): array
    {
        return [
            'zero as string'          => ['0'],
            'zero as int'             => [0],
            'negative integer string' => ['-1'],
            'negative decimal string' => ['-1.50'],
            'more than two decimals'  => ['10.123'],
            'leading zero integer'    => ['01'],
            'leading zero decimal'    => ['01.50'],
            'empty string'            => [''],
            'spaces only'             => ['   '],
            'comma separator'         => ['10,50'],
            'trailing dot'            => ['10.'],
            'dot only'                => ['.'],
            'non numeric'             => ['abc'],
            'alphanumeric'            => ['10a'],
            'bool true'               => [true],
            'bool false'              => [false],
            'float'                   => [10.5],
            'array'                   => [[10]],
            'object'                  => [new \stdClass()],
        ];
    }

    /**
     * @dataProvider invalidAmountProvider
     *
     * @param mixed $amount
     *
     * @return void
     */
    public function testRejectsInvalidAmounts($amount): void
    {
        $parameter = new AmountParameter('Subtotal', 'Subtotal_P');
        $this->expectException(NotValidParameterException::class);
        $this->expectExceptionMessage('Invalid Subtotal_P:');
        $parameter->setValue($amount);
    }
}
