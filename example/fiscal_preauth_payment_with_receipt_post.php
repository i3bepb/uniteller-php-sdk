<?php

use Tmconsulting\Uniteller\Parameter\Enum\CallbackFields;

require_once __DIR__ . '/confirm_operation.php';
confirmExampleOperation('fiscal_preauth_payment_with_receipt_post', 'Register a fiscal preauthorization');

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $password, $email, $returnOk, $returnNo;

/**
 * Оплата с преавторизацией и фискализацией
 */
$httpFactory = new \GuzzleHttp\Psr7\HttpFactory();
$uniteller->withHttpTransport(
    new \GuzzleHttp\Client(['timeout' => 10]),
    $httpFactory,
    $httpFactory
);
$builder = $uniteller->fiscalPreAuthPaymentRegistration();

$orderId = 'fiscal_preauth_advance_post_' . bin2hex(random_bytes(8));
$builder->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($orderId)
    ->setSubtotal('50.00')
    ->setUrlReturnOk($returnOk)
    ->setUrlReturnNo($returnNo)
    ->setCallbackFields([CallbackFields::BILL_NUMBER])
    ->setEmail($email);

$uriWithReceipt = htmlspecialchars($builder->process()->getUrl(), ENT_QUOTES, 'UTF-8');

echo <<< HTML
<p>Номер заказа — <code>{$orderId}</code></p>
    <p>Оплата с преавторизацией и фискализацией (POST)</p>
    <p>Регистрация через POST использует Preauth=1. Режим печати чека аванса через этот запрос не задаётся.</p>
    <a href="{$uriWithReceipt}" target="_blank" rel="noopener noreferrer">Перейти к оплате</a>
    <br>
HTML;
