<?php

use Tmconsulting\Uniteller\Parameter\Enum\CallbackFields;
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
use Tmconsulting\Uniteller\Uniteller;

require __DIR__ . '/credentials.php';

global $shopId, $password, $email;

/**
 * Оплата с фискализацией
 */
$httpFactory = new \GuzzleHttp\Psr7\HttpFactory();
$uniteller = (new Uniteller(true))
    ->withLogger(new \ShowInBrowserLogger())
    ->withHttpTransport(
        new \GuzzleHttp\Client(),
        new \GuzzleHttp\Psr7\HttpFactory(),
        new \GuzzleHttp\Psr7\HttpFactory()
    );

$builderWithReceipt = $uniteller->fiscalPayment();

/**
 * Данные для чека
 */
$item = new Item('Билет', '50.00', 1, Unit::PIECE, '50.00', Vat::FIVE, Payattr::FULL_PAYMENT, Lineattr::SERVICE, null);
$payment = new PaymentInfo(Kind::CARD, TypePaymentMethod::WITHOUT_ADDITIONAL, '50.00');
$receipt = new Receipt(
    Taxmode::SIMPLIFIED_INCOME_MINUS_EXPENSES,
    [$item],
    [$payment],
    '50.00'
);

$builderWithReceipt->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId('receipt_order_3_post')
    ->setSubtotal('50.00')
    ->setUrlReturnOk('https://google.com/?q=success')
    ->setUrlReturnNo('https://google.com/?q=failure')
    ->setReceipt($receipt)
    ->setCallbackFields([CallbackFields::BILL_NUMBER])
    ->setEmail($email);

$uriWithReceipt = htmlspecialchars($builderWithReceipt->process()->getUrl(), ENT_QUOTES, 'UTF-8');

echo <<< HTML
    <h2>Оплата с фискализацией (POST)</h2>
    <br>
    <a href="{$uriWithReceipt}" target="_blank">{$uriWithReceipt}</a>
    <br>
HTML;
