<?php

use Tmconsulting\Uniteller\Uniteller;
require __DIR__ . '/credentials.php';

global $shopId, $password, $email;

$httpFactory = new \GuzzleHttp\Psr7\HttpFactory();
$uniteller = (new Uniteller())
    ->withLogger(new \ShowInBrowserLogger())
    ->withHttpTransport(new \GuzzleHttp\Client(['timeout' => 10]), $httpFactory, $httpFactory);
$builderRecurrentStart = $uniteller->recurrentStartPaymentRegistration();

/**
 * Стартовый платеж для рекуррентных платежей
 */
$builderRecurrentStart->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId('start_recurrent_order_5_post')
    ->setSubtotal(20)
    ->setLifetime(360)
    ->setUrlReturnOk('https://google.ru/?q=success')
    ->setUrlReturnNo('https://google.ru/?q=failure')
    ->setEmail($email);

$uriRecurrentStart = htmlspecialchars($builderRecurrentStart->process()->getUrl(), ENT_QUOTES, 'UTF-8');

echo <<< HTML
    <h2>Стартовый рекуррентый платеж (POST)</h2>
    <br>
    <a href="{$uriRecurrentStart}" target="_blank">{$uriRecurrentStart}</a>
    <br>
HTML;
