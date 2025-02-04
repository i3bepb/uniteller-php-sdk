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
confirmExampleOperation('fiscal_cancel', 'Refund the full 50.00 test order in $fiscalCancelOrderId');

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $password, $email, $fiscalCancelOrderId;

if (!is_string($fiscalCancelOrderId) || trim($fiscalCancelOrderId) === '') {
    http_response_code(400);
    exit('Set $fiscalCancelOrderId in credentials.php.');
}

$uniteller->withHttpTransport(
    new \GuzzleHttp\Client(),
    new \GuzzleHttp\Psr7\HttpFactory(),
    new \GuzzleHttp\Psr7\HttpFactory()
);

// Позиции и сумма должны соответствовать исходному чеку из fiscal_payment_post.php.
$sum = '50.00';
$item = new Item('Билет', $sum, 1, Unit::PIECE, $sum, Vat::FIVE, Payattr::FULL_PAYMENT, Lineattr::SERVICE);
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

// При полной отмене с чеком Subtotal не передаётся.
$builder = $uniteller->fiscalCancel();

$builder->setShopId($shopId)
    ->setPassword($password)
    ->setReceipt($receipt)
    ->setOrderId($fiscalCancelOrderId);

$results = $builder->process();

echo 'Код результата отмены — ', htmlspecialchars($results->getCode(), ENT_QUOTES, 'UTF-8');
