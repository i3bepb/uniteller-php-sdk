<?php

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $login, $password, $resultsOrderId;

$uniteller->withHttpTransport(
    new \GuzzleHttp\Client(),
    new \GuzzleHttp\Psr7\HttpFactory(),
    new \GuzzleHttp\Psr7\HttpFactory()
);
$builder = $uniteller->fiscalResults();

$builder->setShopId($shopId)
    ->setLogin($login)
    ->setPassword($password);

if (is_string($resultsOrderId) && $resultsOrderId !== '') {
    $builder->setOrderId($resultsOrderId);
}

$results = $builder->process();

echo 'Получено записей — ', count($results);
