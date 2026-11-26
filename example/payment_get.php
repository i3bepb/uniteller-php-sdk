<?php

use Tmconsulting\Uniteller\Parameter\Enum\CallbackFields;
use Tmconsulting\Uniteller\Uniteller;

require __DIR__ . '/credentials.php';

global $shopId, $login, $password, $email, $phone;

$uniteller = (new Uniteller())
    ->withLogger(new \ShowInBrowserLogger())
    ->withLoggingPolicy(new \Tmconsulting\Uniteller\Support\LoggingPolicy(true));
$builder = $uniteller->payment();

/**
 * Оплата
 */
$builder->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId('simple_order_35')
    ->setSubtotal(50)
    ->setLifetime(360)
    ->setOrderLifetime(360)
    ->setCallbackFields([
        CallbackFields::CARD_IDP,
        CallbackFields::CARD_NUMBER,
        CallbackFields::BILL_NUMBER,
    ])
    ->setPhone($phone)
    ->setPhoneVerified($phone)
    ->setUrlReturnOk('https://google.ru/?q=success')
    ->setUrlReturnNo('https://google.ru/?q=failure')
    ->setEmail($email);


$uri = $builder->generateUrl()->getUrl();

echo <<< HTML
    <h2>Простая оплата</h2>
    <br>
    <a href="{$uri}" target="_blank">{$uri}</a>
    <br>
HTML;
