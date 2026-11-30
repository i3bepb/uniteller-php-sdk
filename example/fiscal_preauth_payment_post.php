<?php

use Tmconsulting\Uniteller\Uniteller;
use Tmconsulting\Uniteller\Parameter\Enum\CallbackFields;

require __DIR__ . '/credentials.php';

global $shopId, $password, $email;

/**
 * Оплата с преавторизацией и фискализацией (без чека аванса)
 */
$httpFactory = new \GuzzleHttp\Psr7\HttpFactory();
$uniteller = (new Uniteller())
    ->withLogger(new \ShowInBrowserLogger())
    ->withHttpTransport(
        new \GuzzleHttp\Client(),
        new \GuzzleHttp\Psr7\HttpFactory(),
        new \GuzzleHttp\Psr7\HttpFactory()
    );
$builder = $uniteller->fiscalPreAuthPaymentRegistration();

$builder->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId('fiscal_preauth_order_without_receipt_1_post')
    ->setSubtotal('50.00')
    ->setUrlReturnOk('https://google.com/?q=success')
    ->setUrlReturnNo('https://google.com/?q=failure')
    ->setCallbackFields([CallbackFields::BILL_NUMBER])
    ->setEmail($email);

$uriWithReceipt = htmlspecialchars($builder->process()->getUrl(), ENT_QUOTES, 'UTF-8');

echo <<< HTML
    <p>Оплата с преавторизацией и фискализацией (POST)</p>
    <a href="{$uriWithReceipt}" target="_blank">{$uriWithReceipt}</a>
    <br>
HTML;
