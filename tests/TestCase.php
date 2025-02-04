<?php

namespace Tmconsulting\Uniteller\Tests;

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

class TestCase extends \PHPUnit\Framework\TestCase
{
    protected function readProperty(object $object, string $name)
    {
        $property = new \ReflectionProperty($object, $name);
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }

        return $property->getValue($object);
    }

    protected function sampleReceipt(string $total, ?array $optional = null): Receipt
    {
        return new Receipt(
            Taxmode::SIMPLIFIED_INCOME,
            [new Item('Test', $total, 1, Unit::PIECE, $total, Vat::FIVE, Payattr::FULL_PAYMENT, Lineattr::SERVICE)],
            [new PaymentInfo(Kind::CARD, TypePaymentMethod::WITHOUT_ADDITIONAL, $total)],
            $total,
            null,
            $optional
        );
    }

    /**
     * @param $filename
     * @param string $type
     * @return bool|string
     */
    protected function getStubContents($filename, $type='xml')
    {
        return file_get_contents(__DIR__ . "/stub/$filename.$type");
    }
}
