<?php

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $password, $email, $returnOk, $returnNo;

$builderRecurrentStart = $uniteller->recurrentStartPayment();
$orderId = 'recurrent_get_' . bin2hex(random_bytes(8));

/**
 * Стартовый платеж для рекуррентных платежей
 */
$builderRecurrentStart->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($orderId)
    ->setSubtotal(20)
    ->setLifetime(360)
    ->setUrlReturnOk($returnOk)
    ->setUrlReturnNo($returnNo)
    ->setEmail($email);

$uriRecurrentStart = htmlspecialchars($builderRecurrentStart->process()->getUrl(), ENT_QUOTES, 'UTF-8');

echo <<< HTML
    <h2>Родительский платёж (GET)</h2>
    <p>Номер заказа — <code>{$orderId}</code>. После успешной оплаты укажите его в credentials.php для повторного списания.</p>
    <br>
    <a href="{$uriRecurrentStart}" target="_blank" rel="noopener noreferrer">Перейти к оплате</a>
    <br>
HTML;
