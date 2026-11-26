<?php

use Tmconsulting\Uniteller\Uniteller;

require __DIR__ . '/credentials.php';

global $shopId, $password;

$uniteller = (new Uniteller(true))
    ->withLogger(new \ShowInBrowserLogger())
    ->withHttpTransport(
        new \GuzzleHttp\Client(),
        new \GuzzleHttp\Psr7\HttpFactory(),
        new \GuzzleHttp\Psr7\HttpFactory()
    );
$builder = $uniteller->cancel();

$builder->setShopId($shopId)
    ->setPassword($password)
    ->setFormat(\Tmconsulting\Uniteller\Request\Format::XML)
    ->setSubtotal('29.00') // Для частичного возврата укажите сумму.
    ->setOrderId('simple_order_34');

$results = $builder->process();

var_dump($results);
