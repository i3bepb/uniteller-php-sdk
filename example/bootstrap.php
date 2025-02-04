<?php

use Tmconsulting\Uniteller\Uniteller;

require_once __DIR__ . '/credentials.php';

$returnOk = $returnOk ?? 'https://shop.example/payment/success';
$returnNo = $returnNo ?? 'https://shop.example/payment/failure';

ini_set('display_errors', '0');

$uniteller = new Uniteller();
if (($debug ?? false) === true) {
    $uniteller->withLogger(new ShowInBrowserLogger())->withDebug();
}

return $uniteller;
