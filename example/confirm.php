<?php

require_once __DIR__ . '/confirm_operation.php';
confirmExampleOperation('confirm', 'Confirm the full amount for the test RRN in credentials.php ($preAuthBillNumber)');

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $login, $password, $preAuthBillNumber;

if (!is_string($preAuthBillNumber) || !preg_match('/\A[0-9]{12}\z/', $preAuthBillNumber)) {
    http_response_code(400);
    exit('Укажите в credentials.php строку $preAuthBillNumber из 12 цифр для тестовой преавторизации.');
}

$uniteller->withHttpTransport(
    new \GuzzleHttp\Client(['timeout' => 10]),
    new \GuzzleHttp\Psr7\HttpFactory(),
    new \GuzzleHttp\Psr7\HttpFactory()
);
$builder = $uniteller->confirm();

$builder->setShopId($shopId)
    ->setLogin($login)
    ->setPassword($password)
    ->setBillNumber($preAuthBillNumber);

$results = $builder->process();

foreach ($results as $order) {
    echo 'Статус — ', htmlspecialchars($order->getStatus() ?? 'неизвестен', ENT_QUOTES, 'UTF-8'), '<br>';
}
