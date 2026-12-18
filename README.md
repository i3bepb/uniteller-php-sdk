# Uniteller PHP SDK

[Русский](README_RU.md)

Unofficial PHP SDK for Uniteller online payment processing. This is an independently maintained fork of the [original SDK](https://github.com/tmconsulting/uniteller-php-sdk), packaged as `i3bepb/uniteller-php-sdk`.

## Supported operations

| Operation | Methods |
| --- | --- |
| Payments, including payments with fiscal receipts | `payment()`, `fiscalPayment()` |
| Two-stage payments | `preAuthPayment()`, `fiscalPreAuthPayment()`, `confirm()`, `fiscalConfirm()` |
| Order registration to obtain a payment link | `paymentRegistration()` and its variants |
| Recurring payments | `recurrentStartPayment()`, `recurrentContinuePayment()` |
| Fast Payment System (SBP) payments | `sbpPayment()`, `sbpFiscalPayment()`, and B2B variants |
| Cancellations, refunds, and results | `cancel()`, `fiscalCancel()`, `results()`, `fiscalResults()` |
| Order status notifications | `callback()` |

## Installation

The package declares compatibility with PHP 7.2.5 through the rest of the 7.x series and with PHP 8.x. It requires the JSON, DOM, SimpleXML, and libxml extensions, plus implementations of PSR-18 and PSR-17. The examples below use Guzzle, which provides both.

Once the package is published on Packagist:

```sh
composer require i3bepb/uniteller-php-sdk guzzlehttp/guzzle
```

Until then, install from the `dev` branch:

```sh
composer config repositories.uniteller vcs https://github.com/i3bepb/uniteller-php-sdk.git
composer require 'i3bepb/uniteller-php-sdk:dev-dev' guzzlehttp/guzzle
```

## Your first payment

Pass the shop ID and password from your application's configuration. Use your own unique order identifier for `$orderId`.

```php
use Tmconsulting\Uniteller\Uniteller;

$uniteller = new Uniteller();

$payment = $uniteller->payment()
    ->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($orderId)
    ->setSubtotal('100.50')
    ->setUrlReturnOk('https://shop.example/payment/success')
    ->setUrlReturnNo('https://shop.example/payment/failure')
    ->process();

$paymentUrl = $payment->getUrl();
```

This call builds a signed URL without making a request to Uniteller. Use your application's redirect mechanism to send the customer to `$paymentUrl`. A return to the success page is not proof of payment. Update the order status based on a verified notification or an API result from Uniteller.

## API requests

For operations that send requests to Uniteller (such as order registration, confirmation, refunds, and retrieving results), configure the HTTP transport before calling the operation:

```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;

$factory = new HttpFactory();
$uniteller->withHttpTransport(new Client(), $factory, $factory);
```

## Uniteller notifications

Set the handler URL in the shop settings. The SDK reads the POST fields from `$_POST`, verifies the notification signature and, if a receipt is supplied, verifies its separate signature. JSON notifications are not yet supported; use a form-encoded POST.

```php
use Tmconsulting\Uniteller\Exception\UnitellerRuntimeException;
use Tmconsulting\Uniteller\Uniteller;

try {
    $notification = (new Uniteller())
        ->callback()
        ->setPassword($password)
        ->process();
} catch (UnitellerRuntimeException $e) {
    $status = $e->getCode();
    http_response_code(in_array($status, [400, 403, 405], true) ? $status : 500);
    exit;
}

// Your application's handler checks the order and saves its new status.
$applyPaymentUpdate($notification);

http_response_code(200);
echo 'OK';
```

Check that the notification belongs to your order and that the amount, when provided, matches what you expect. Uniteller may retry notifications, so processing the same notification again must not duplicate actions on the order. Return HTTP 200 only after processing succeeds.

## Logging and debugging

Pass a PSR-3 logger with `withLogger($logger)`. By default, the SDK masks sensitive fields it recognizes in regular logs. Debug mode is off by default.

To inspect signature calculation locally, create a separate SDK instance and enable debug mode before creating a builder:

```php
$debugUniteller = (new Uniteller())
    ->withLogger($logger)
    ->withDebug();
```

**Use test data only. Do not enable debug mode in production.** The `uniteller.signature.calculated` event logs the original inputs, including the shop password and, if supplied, the receipt and customer data, along with intermediate hashes and the final signature. Masking does not apply to this event. Do not send these entries to shared logs or support. Discard the debug instance when you are done.

## Migrating from the original package

Changing the dependency name alone is not enough. Replace the old `Client` with the `Uniteller` facade and its operation builders. The `Tmconsulting\Uniteller` namespace is unchanged, so do not install this fork and the original package together.

## Tests and examples

Integration examples are in [`example/`](example/). Run the tests from the repository root:

```sh
composer install
vendor/bin/phpunit
```

One test uses Xdebug to inspect an HTTP header. If Xdebug is unavailable, you can run the rest of the suite with:

```sh
vendor/bin/phpunit --filter '^(?!.*testGoSendsHeader)'
```

## License

[MIT](LICENSE). The original project's copyright notice is retained.
