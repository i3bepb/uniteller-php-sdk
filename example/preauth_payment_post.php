<?php

use Tmconsulting\Uniteller\Uniteller;
require __DIR__ . '/credentials.php';

global $shopId, $password, $email;

$httpFactory = new \GuzzleHttp\Psr7\HttpFactory();
$uniteller = (new Uniteller())
    ->withLogger(new \ShowInBrowserLogger())
    ->withHttpTransport(new \GuzzleHttp\Client(['timeout' => 10]), $httpFactory, $httpFactory);
$builder = $uniteller->preAuthPaymentRegistration();

/**
 * Оплата с преавторизацией
 */
$builder->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId('preauth_order_10_post')
    ->setSubtotal(10)
    ->setLifetime(360)
    ->setUrlReturnOk('https://google.com/?q=success')
    ->setUrlReturnNo('https://google.com/?q=failure')
    ->setEmail($email);

$uri = htmlspecialchars($builder->process()->getUrl(), ENT_QUOTES, 'UTF-8');

echo <<< HTML
    <p>Оплата с преавторизацией (POST)</p>
    <a href="{$uri}" target="_blank">{$uri}</a>
    <br>
HTML;
