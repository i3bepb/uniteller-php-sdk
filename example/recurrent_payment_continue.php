<?php

require_once __DIR__ . '/confirm_operation.php';
confirmExampleOperation('recurrent_payment_continue', 'Charge 20.00 using the test parent order in credentials.php');

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $password, $recurrentParentOrderId, $recurrentOrderId;

if (!is_string($recurrentParentOrderId) || trim($recurrentParentOrderId) === ''
    || !is_string($recurrentOrderId) || trim($recurrentOrderId) === ''
    || $recurrentOrderId === $recurrentParentOrderId) {
    http_response_code(400);
    exit('Укажите в credentials.php номер оплаченного заказа $recurrentParentOrderId и новый номер $recurrentOrderId.');
}

$httpFactory = new \GuzzleHttp\Psr7\HttpFactory();
$uniteller->withHttpTransport(new \GuzzleHttp\Client(['timeout' => 10]), $httpFactory, $httpFactory);
$builder = $uniteller->recurrentContinuePayment();

$builder->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($recurrentOrderId)
    ->setSubtotal('20.00')
    ->setParentOrderId($recurrentParentOrderId);

$results = $builder->process();

foreach ($results as $order) {
    echo 'Статус — ', htmlspecialchars($order->getStatus() ?? 'неизвестен', ENT_QUOTES, 'UTF-8'), '<br>';
}
