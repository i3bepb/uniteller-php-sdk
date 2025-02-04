<?php

use Tmconsulting\Uniteller\Parameter\Enum\CallbackFields;

require_once __DIR__ . '/confirm_operation.php';
confirmExampleOperation('payment_post', 'Register a payment');

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $password, $email, $returnOk, $returnNo;

$httpFactory = new \GuzzleHttp\Psr7\HttpFactory();
$uniteller->withHttpTransport(new \GuzzleHttp\Client(['timeout' => 10]), $httpFactory, $httpFactory);
$builder = $uniteller->paymentRegistration();

/**
 * Оплата
 */
$orderId = 'payment_post_' . bin2hex(random_bytes(8));
$builder->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($orderId)
    ->setSubtotal('50.00')
    ->setLifetime(360)
    ->setOrderLifetime(360)
    ->setCallbackFields([
        CallbackFields::CARD_NUMBER,
        CallbackFields::BILL_NUMBER,
    ])
    ->setUrlReturnOk($returnOk)
    ->setUrlReturnNo($returnNo)
    ->setEmail($email);

$uri = htmlspecialchars($builder->process()->getUrl(), ENT_QUOTES, 'UTF-8');

echo <<< HTML
<p>Номер заказа — <code>{$orderId}</code></p>
    <h2>Простая оплата (POST)</h2>
    <br>
    <a href="{$uri}" target="_blank" rel="noopener noreferrer">Перейти к оплате</a>
    <br>
HTML;
