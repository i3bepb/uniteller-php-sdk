<?php

use Tmconsulting\Uniteller\Uniteller;
require __DIR__ . '/credentials.php';

global $shopId, $password, $email;

$httpFactory = new \GuzzleHttp\Psr7\HttpFactory();
$uniteller = (new Uniteller())
    ->withLogger(new \ShowInBrowserLogger())
    ->withHttpTransport(new \GuzzleHttp\Client(['timeout' => 10]), $httpFactory, $httpFactory);
$builder = $uniteller->sbpPaymentRegistration();

/**
 * СБП
 */
$builder->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId('sbp_order_test_9_post')
    ->setSubtotal(2)
    ->setLifetime(300)
    ->setUrlReturnOk('https://google.com/?q=success')
    ->setUrlReturnNo('https://google.com/?q=failure')
    ->setEmail($email);

$uriFast = htmlspecialchars($builder->process()->getUrl(), ENT_QUOTES, 'UTF-8');

echo <<< HTML
    <h2>Оплата СБП (POST)</h2>
    <br>
    <a href="{$uriFast}" target="_blank">{$uriFast}</a>
    <br>
HTML;
