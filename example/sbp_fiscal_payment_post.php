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
confirmExampleOperation('sbp_fiscal_payment_post', 'Register a fiscal SBP payment');

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $password, $email, $returnOk, $returnNo;

$httpFactory = new \GuzzleHttp\Psr7\HttpFactory();
$uniteller->withHttpTransport(new \GuzzleHttp\Client(['timeout' => 10]), $httpFactory, $httpFactory);
$builder = $uniteller->sbpFiscalPaymentRegistration();

/**
 * Данные для чека
 */
$item = new Item('Демонстрация', 1, 2, Unit::PIECE, 2, Vat::FIVE, Payattr::FULL_PAYMENT, Lineattr::SERVICE, null);
$payment = new PaymentInfo(Kind::CARD, TypePaymentMethod::WITHOUT_ADDITIONAL, 2);
$receipt = new Receipt(
    Taxmode::SIMPLIFIED_INCOME_MINUS_EXPENSES,
    [$item],
    [$payment],
    2,
    null,
    null,
    new Customer(null, $email),
    null,
    1 // Продажа через интернет, ФФД 1.2.
);

/**
 * СБП
 */
$orderId = 'sbp_fiscal_post_' . bin2hex(random_bytes(8));
$builder->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($orderId)
    ->setSubtotal(2)
    ->setUrlReturnOk($returnOk)
    ->setUrlReturnNo($returnNo)
    ->setReceipt($receipt)
    ->setEmail($email);

$uriFast = htmlspecialchars($builder->process()->getUrl(), ENT_QUOTES, 'UTF-8');

echo <<< HTML
<p>Номер заказа — <code>{$orderId}</code></p>
    <h2>Оплата СБП (POST)</h2>
    <br>
    <a href="{$uriFast}" target="_blank" rel="noopener noreferrer">Перейти к оплате</a>
    <br>
HTML;
