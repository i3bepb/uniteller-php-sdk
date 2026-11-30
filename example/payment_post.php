<?php

use Tmconsulting\Uniteller\Parameter\Enum\CallbackFields;
use Tmconsulting\Uniteller\Uniteller;

require __DIR__ . '/credentials.php';

global $shopId, $password, $email;

$httpFactory = new \GuzzleHttp\Psr7\HttpFactory();
$uniteller = (new Uniteller())
    ->withLogger(new \ShowInBrowserLogger())
    ->withHttpTransport(new \GuzzleHttp\Client(['timeout' => 10]), $httpFactory, $httpFactory);
$builder = $uniteller->paymentRegistration();

/**
 * Оплата
 */
$builder->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId('simple_order_1_post')
    ->setSubtotal('50.00')
    ->setLifetime(360)
    ->setOrderLifetime(360)
    ->setCallbackFields([
        CallbackFields::CARD_NUMBER,
        CallbackFields::BILL_NUMBER,
    ])
    ->setUrlReturnOk('https://google.ru/?q=success')
    ->setUrlReturnNo('https://google.ru/?q=failure')
    ->setEmail($email);

$uri = htmlspecialchars($builder->process()->getUrl(), ENT_QUOTES, 'UTF-8');

echo <<< HTML
    <h2>Простая оплата (POST)</h2>
    <br>
    <a href="{$uri}" target="_blank">{$uri}</a>
    <br>
HTML;
