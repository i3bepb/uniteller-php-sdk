<?php

use Tmconsulting\Uniteller\Exception\UnitellerRuntimeException;
use Tmconsulting\Uniteller\Uniteller;

require_once __DIR__ . '/credentials.php';

ini_set('display_errors', '0');

try {
    // Уведомления обрабатываем без вывода отладочных данных в HTTP-ответ.
    $orderCallback = (new Uniteller())->callback()
        ->setPassword($password)
        ->process();
} catch (UnitellerRuntimeException $e) {
    $status = $e->getCode();
    http_response_code(in_array($status, [400, 403, 405], true) ? $status : 500);
    exit;
}

if ($orderCallback->hasReceipts()) {
    foreach ($orderCallback->getReceipts() as $receipt) {
        // Обработка фискализированного чека.
    }
}

echo 'Ok!';