<?php

use Tmconsulting\Uniteller\Parameter\Enum\CallbackFields;

require_once __DIR__ . '/confirm_operation.php';
confirmExampleOperation('preauth_payment_post', 'Register a preauthorization');

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $password, $email, $returnOk, $returnNo;

$httpFactory = new \GuzzleHttp\Psr7\HttpFactory();
$uniteller->withHttpTransport(new \GuzzleHttp\Client(['timeout' => 10]), $httpFactory, $httpFactory);
$builder = $uniteller->preAuthPaymentRegistration();

/**
 * Оплата с преавторизацией
 */
$orderId = 'preauth_post_' . bin2hex(random_bytes(8));
$builder->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($orderId)
    ->setSubtotal(10)
    ->setLifetime(360)
    ->setCallbackFields([CallbackFields::BILL_NUMBER])
    ->setUrlReturnOk($returnOk)
    ->setUrlReturnNo($returnNo)
    ->setEmail($email);

$uri = htmlspecialchars($builder->process()->getUrl(), ENT_QUOTES, 'UTF-8');

echo <<< HTML
<p>Номер заказа — <code>{$orderId}</code></p>
    <p>Оплата с преавторизацией (POST)</p>
    <a href="{$uri}" target="_blank" rel="noopener noreferrer">Перейти к оплате</a>
    <p>Для подтверждения укажите BillNumber из уведомления authorized в credentials.php.</p>
    <a href="/confirm.php">/confirm.php</a>
    <br>
HTML;
