<?php

use Tmconsulting\Uniteller\Receipt\Customer;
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

require_once __DIR__ . '/confirm_operation.php';
confirmExampleOperation('fiscal_confirm', 'Capture 50.00 for the test order in $fiscalConfirmOrderId');

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $password, $email, $fiscalConfirmOrderId;

if (!is_string($fiscalConfirmOrderId) || trim($fiscalConfirmOrderId) === '') {
    http_response_code(400);
    exit('Set $fiscalConfirmOrderId in credentials.php.');
}

$uniteller->withHttpTransport(
    new \GuzzleHttp\Client(),
    new \GuzzleHttp\Psr7\HttpFactory(),
    new \GuzzleHttp\Psr7\HttpFactory()
);
$builder = $uniteller->fiscalConfirm();

/**
 * Данные для чека
 */
$sum = '50.00';
$item = new Item('АэроБилет', $sum, 1, Unit::PIECE, $sum, Vat::FIVE, Payattr::FULL_PAYMENT, Lineattr::SERVICE, null);
$payment = new PaymentInfo(Kind::CARD, TypePaymentMethod::WITHOUT_ADDITIONAL, $sum);
$receipt = new Receipt(
    Taxmode::SIMPLIFIED_INCOME_MINUS_EXPENSES,
    [$item],
    [$payment],
    $sum,
    null,
    null,
    new Customer(null, $email),
    null,
    1 // Продажа через интернет, ФФД 1.2.
);

$builder->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($fiscalConfirmOrderId)
    ->setSubtotal($sum)
    ->setReceipt($receipt);

$results = $builder->process();

echo 'Код результата подтверждения — ', $results->getResult();
