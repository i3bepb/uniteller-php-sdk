<?php

require_once __DIR__ . '/confirm_operation.php';
confirmExampleOperation('cancel', 'Cancel or refund a payment');

$uniteller = require __DIR__ . '/bootstrap.php';

global $shopId, $password, $cancelOrderId, $cancelSubtotal;

if (!is_string($cancelOrderId) || trim($cancelOrderId) === ''
    || !is_string($cancelSubtotal) || trim($cancelSubtotal) === '') {
    http_response_code(400);
    exit('Set $cancelOrderId and $cancelSubtotal (amount or "full") in credentials.php.');
}

$uniteller->withHttpTransport(
    new \GuzzleHttp\Client(),
    new \GuzzleHttp\Psr7\HttpFactory(),
    new \GuzzleHttp\Psr7\HttpFactory()
);
$builder = $uniteller->cancel();

$builder->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($cancelOrderId);
if ($cancelSubtotal !== 'full') {
    $builder->setSubtotal($cancelSubtotal);
}

$results = $builder->process();

foreach ($results as $order) {
    echo 'Статус — ', htmlspecialchars($order->getStatus() ?? 'неизвестен', ENT_QUOTES, 'UTF-8'), '<br>';
}
