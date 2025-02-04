<?php

use Tmconsulting\Uniteller\Parameter\Enum\CallbackFields;

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $password, $email, $returnOk, $returnNo;

$builder = $uniteller->preAuthPayment();

/**
 * Оплата с преавторизацией
 */
$orderId = 'preauth_get_' . bin2hex(random_bytes(8));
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
    <p>Оплата с преавторизацией</p>
    <a href="{$uri}" target="_blank" rel="noopener noreferrer">Перейти к оплате</a>
    <br>
    <p>Для подтверждения укажите BillNumber из уведомления authorized в credentials.php.</p>
    <a href="/confirm.php">/confirm.php</a>
    <br>
<p>Перед отменой укажите в credentials.php номер этого заказа и сумму или full.</p>
    <a href="/cancel.php">/cancel.php</a>
    <br>
HTML;
