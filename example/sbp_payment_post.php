<?php

require_once __DIR__ . '/confirm_operation.php';
confirmExampleOperation('sbp_payment_post', 'Register an SBP payment');

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $password, $email, $returnOk, $returnNo;

$httpFactory = new \GuzzleHttp\Psr7\HttpFactory();
$uniteller->withHttpTransport(new \GuzzleHttp\Client(['timeout' => 10]), $httpFactory, $httpFactory);
$builder = $uniteller->sbpPaymentRegistration();

/**
 * СБП
 */
$orderId = 'sbp_post_' . bin2hex(random_bytes(8));
$builder->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($orderId)
    ->setSubtotal(2)
    ->setLifetime(300)
    ->setUrlReturnOk($returnOk)
    ->setUrlReturnNo($returnNo)
    ->setEmail($email);

$uriFast = htmlspecialchars($builder->process()->getUrl(), ENT_QUOTES, 'UTF-8');

echo <<< HTML
<p>Номер заказа — <code>{$orderId}</code></p>
    <h2>Оплата СБП (POST)</h2>
    <br>
    <a href="{$uriFast}" target="_blank" rel="noopener noreferrer">Перейти к оплате</a>
    <br>
HTML;
