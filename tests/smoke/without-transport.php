<?php

use Tmconsulting\Uniteller\Exception\Configuration\ConfigurationException;
use Tmconsulting\Uniteller\Uniteller;

require $argv[1];

if (class_exists('GuzzleHttp\Client') || class_exists('PHPUnit\Framework\TestCase')) {
    throw new RuntimeException('Unexpected SDK development dependencies in the consumer.');
}

$sdk = new Uniteller();
$link = $sdk->payment()
    ->setShopId('test-shop')
    ->setPassword('test-password')
    ->setOrderId('smoke-order')
    ->setSubtotal('10.00')
    ->setUrlReturn('https://merchant.test/return')
    ->process();

$url = parse_url($link->getUrl());
parse_str($url['query'] ?? '', $parameters);
if (($url['scheme'] ?? null) !== 'https'
    || ($url['host'] ?? null) !== 'wpay.uniteller.ru'
    || ($url['path'] ?? null) !== '/pay'
    || ($parameters['Order_IDP'] ?? null) !== 'smoke-order'
    || empty($parameters['Signature'])
) {
    throw new RuntimeException('The local payment URL is incomplete.');
}

try {
    $sdk->results()
        ->setShopId('test-shop')
        ->setPassword('test-password')
        ->setOrderId('smoke-order')
        ->process();
} catch (ConfigurationException $exception) {
    if (strpos($exception->getMessage(), 'withHttpTransport()') === false) {
        throw $exception;
    }

    echo "Local payment works; API requests require an explicitly configured transport.\n";
    exit(0);
}

throw new RuntimeException('Expected an HTTP transport configuration error.');
