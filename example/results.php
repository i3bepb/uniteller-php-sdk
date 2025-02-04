<?php

use Tmconsulting\Uniteller\Parameter\Enum\SFields;

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $login, $password, $resultsOrderId;

$uniteller->withHttpTransport(
    new \GuzzleHttp\Client(),
    new \GuzzleHttp\Psr7\HttpFactory(),
    new \GuzzleHttp\Psr7\HttpFactory()
);
$builder = $uniteller->results();


$builder
    ->setShopId($shopId)
    ->setLogin($login)
    ->setPassword($password)
    ->setSFields([
        SFields::ORDER_NUMBER,
        SFields::BILL_NUMBER,
        SFields::QRC_ID,
        SFields::SBER_ORDER_ID,
        SFields::SUM,
    ]);

if (is_string($resultsOrderId) && $resultsOrderId !== '') {
    $builder->setOrderId($resultsOrderId);
}

$results = $builder->process();

echo 'Получено записей — ', count($results);