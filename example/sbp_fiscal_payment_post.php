<?php

use Tmconsulting\Uniteller\Uniteller;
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

require __DIR__ . '/credentials.php';

global $shopId, $password, $email;

$httpFactory = new \GuzzleHttp\Psr7\HttpFactory();
$uniteller = (new Uniteller())
    ->withLogger(new \ShowInBrowserLogger())
    ->withHttpTransport(new \GuzzleHttp\Client(['timeout' => 10]), $httpFactory, $httpFactory);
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
    2
);

/**
 * СБП
 */
$builder->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId('fast_payment_system_order_test_8_post')
    ->setSubtotal(2)
    ->setUrlReturnOk('https://google.com/?q=success')
    ->setUrlReturnNo('https://google.com/?q=failure')
    ->setReceipt($receipt)
    ->setEmail($email);

$uriFast = htmlspecialchars($builder->process()->getUrl(), ENT_QUOTES, 'UTF-8');

echo <<< HTML
    <h2>Оплата СБП (POST)</h2>
    <br>
    <a href="{$uriFast}" target="_blank">{$uriFast}</a>
    <br>
HTML;
