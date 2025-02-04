<?php

use Tmconsulting\Uniteller\Parameter\Enum\CallbackFields;

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $password, $email, $returnOk, $returnNo;

/**
 * Оплата с преавторизацией и фискализацией (с чеком аванса)
 */
$builder = $uniteller->fiscalPreAuthPaymentWithAdvanceReceipt();

$orderId = 'fiscal_preauth_advance_get_' . bin2hex(random_bytes(8));
$builder->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($orderId)
    ->setSubtotal('50.00')
    ->setLifetime(360)
    ->setUrlReturnOk($returnOk)
    ->setUrlReturnNo($returnNo)
    ->setCallbackFields([CallbackFields::APPROVAL_CODE, CallbackFields::BILL_NUMBER, CallbackFields::TOTAL])
    ->setEmail($email);

$uriWithReceipt = htmlspecialchars($builder->process()->getUrl(), ENT_QUOTES, 'UTF-8');

echo <<< HTML
<p>Номер заказа — <code>{$orderId}</code></p>
    <p>Оплата с преавторизацией и фискализацией (с чеком аванса)</p>
    <a href="{$uriWithReceipt}" target="_blank" rel="noopener noreferrer">Перейти к оплате</a>
    <br>
<p>Для подтверждения укажите номер преавторизации в credentials.php.</p>
<a href="/fiscal_confirm.php">/fiscal_confirm.php</a>
HTML;
