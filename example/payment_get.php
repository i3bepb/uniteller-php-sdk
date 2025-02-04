<?php

use Tmconsulting\Uniteller\Parameter\Enum\CallbackFields;

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $password, $email, $phone, $returnOk, $returnNo;

$builder = $uniteller->payment();

/**
 * Оплата
 */
$orderId = 'payment_get_' . bin2hex(random_bytes(8));
$builder->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($orderId)
    ->setSubtotal(50)
    ->setLifetime(360)
    ->setOrderLifetime(360)
    ->setCallbackFields([
        CallbackFields::CARD_NUMBER,
        CallbackFields::BILL_NUMBER,
    ])
    ->setPhone($phone)
    ->setPhoneVerified($phone)
    ->setUrlReturnOk($returnOk)
    ->setUrlReturnNo($returnNo)
    ->setEmail($email);


$uri = htmlspecialchars($builder->process()->getUrl(), ENT_QUOTES, 'UTF-8');

echo <<< HTML
<p>Номер заказа — <code>{$orderId}</code></p>
    <h2>Простая оплата</h2>
    <br>
    <a href="{$uri}" target="_blank" rel="noopener noreferrer">Перейти к оплате</a>
    <br>
HTML;
