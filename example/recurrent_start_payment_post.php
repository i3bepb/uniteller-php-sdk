<?php

require_once __DIR__ . '/confirm_operation.php';
confirmExampleOperation('recurrent_start_payment_post', 'Register the first recurring payment');

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $password, $email, $returnOk, $returnNo;

$httpFactory = new \GuzzleHttp\Psr7\HttpFactory();
$uniteller->withHttpTransport(new \GuzzleHttp\Client(['timeout' => 10]), $httpFactory, $httpFactory);
$builderRecurrentStart = $uniteller->recurrentStartPaymentRegistration();

/**
 * Стартовый платеж для рекуррентных платежей
 */
$builderRecurrentStart->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId('recurrent_post_' . bin2hex(random_bytes(8)))
    ->setSubtotal(20)
    ->setLifetime(360)
    ->setUrlReturnOk($returnOk)
    ->setUrlReturnNo($returnNo)
    ->setEmail($email);

$registration = $builderRecurrentStart->process();
$uriRecurrentStart = htmlspecialchars($registration->getUrl(), ENT_QUOTES, 'UTF-8');
$orderId = htmlspecialchars($registration->getOrderId(), ENT_QUOTES, 'UTF-8');

echo <<< HTML
    <h2>Родительский платёж (POST)</h2>
    <p>Номер заказа — <code>{$orderId}</code>. После успешной оплаты укажите его в credentials.php для повторного списания.</p>
    <br>
    <a href="{$uriRecurrentStart}" target="_blank" rel="noopener noreferrer">Перейти к оплате</a>
    <br>
HTML;
