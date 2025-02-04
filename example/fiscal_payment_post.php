<?php

use Tmconsulting\Uniteller\Parameter\Enum\CallbackFields;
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
confirmExampleOperation('fiscal_payment_post', 'Register a fiscal payment');

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $password, $email, $returnOk, $returnNo;

/**
 * Оплата с фискализацией
 */
$httpFactory = new \GuzzleHttp\Psr7\HttpFactory();
$uniteller->withHttpTransport(
    new \GuzzleHttp\Client(),
    new \GuzzleHttp\Psr7\HttpFactory(),
    new \GuzzleHttp\Psr7\HttpFactory()
);

$builderWithReceipt = $uniteller->fiscalPaymentRegistration();

/**
 * Данные для чека
 */
$item = new Item('Билет', '50.00', 1, Unit::PIECE, '50.00', Vat::FIVE, Payattr::FULL_PAYMENT, Lineattr::SERVICE, null);
$payment = new PaymentInfo(Kind::CARD, TypePaymentMethod::WITHOUT_ADDITIONAL, '50.00');
$receipt = new Receipt(
    Taxmode::SIMPLIFIED_INCOME_MINUS_EXPENSES,
    [$item],
    [$payment],
    '50.00',
    null,
    null,
    new Customer(null, $email),
    null,
    1 // Продажа через интернет, ФФД 1.2.
);

$orderId = 'fiscal_post_' . bin2hex(random_bytes(8));
$builderWithReceipt->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($orderId)
    ->setSubtotal('50.00')
    ->setUrlReturnOk($returnOk)
    ->setUrlReturnNo($returnNo)
    ->setReceipt($receipt)
    ->setCallbackFields([CallbackFields::BILL_NUMBER])
    ->setEmail($email);

$uriWithReceipt = htmlspecialchars($builderWithReceipt->process()->getUrl(), ENT_QUOTES, 'UTF-8');

echo <<< HTML
<p>Номер заказа — <code>{$orderId}</code></p>
    <h2>Оплата с фискализацией (POST)</h2>
    <br>
<a href="{$uriWithReceipt}" target="_blank" rel="noopener noreferrer">Перейти к оплате</a>
<p>После оплаты укажите номер этого заказа в credentials.php для <a href="/fiscal_cancel.php">полного возврата</a>.</p>
    <br>
HTML;
