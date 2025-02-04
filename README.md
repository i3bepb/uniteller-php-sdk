# Uniteller PHP SDK

[Русский](README_RU.md)

Unofficial PHP SDK for Uniteller online payments. Alexander Zverev (`i3bepb`) maintains this fork of [tmconsulting/uniteller-php-sdk](https://github.com/tmconsulting/uniteller-php-sdk) as `i3bepb/uniteller-php-sdk`.

## Supported operations

| Operation | Methods |
| --- | --- |
| Payments, including payments with fiscal receipts | `payment()`, `fiscalPayment()` |
| Two-stage payments | `preAuthPayment()`, `preAuthPaymentRegistration()`, `fiscalPreAuthPayment()`, `confirm()`, `fiscalConfirm()` |
| Order registration to obtain a payment link | `paymentRegistration()` and its variants |
| Recurring payments | `recurrentStartPayment()`, `recurrentStartPaymentRegistration()`, `recurrentContinuePayment()` |
| Fast Payment System (SBP) payments | `sbpPayment()`, `sbpFiscalPayment()`, and B2B variants |
| Cancellations, refunds, and results | `cancel()`, `fiscalCancel()`, `results()`, `fiscalResults()` |
| Order status notifications | `callback()` |

## Installation

The package requires PHP `^7.2.5 || ^8.0`, the JSON, DOM, SimpleXML and libxml extensions, and the PSR-18 and PSR-17 interfaces. HTTP transport implementations are optional: you do not need them to generate a payment link locally or process a callback. The mbstring functions are available via the native extension or the bundled Composer polyfill. The examples use the Guzzle HTTP client and the factory from `guzzlehttp/psr7`.

Once a release is available on Packagist, install it with Composer.

```sh
composer require i3bepb/uniteller-php-sdk
```

To install from the `dev` branch, add the fork's repository and request version `dev-dev`.

```sh
composer config repositories.uniteller vcs https://github.com/i3bepb/uniteller-php-sdk.git
composer require 'i3bepb/uniteller-php-sdk:dev-dev'
```

## Your first payment

Load Composer's autoloader (`vendor/autoload.php`) if your application has not already done so. Read `$shopId` and `$password` from your shop configuration and use a unique order identifier for `$orderId`.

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

For API operations, install a PSR-18 client and PSR-17 request/stream factories if your application does not already provide them. For example:

```sh
composer require guzzlehttp/guzzle
```

Configure HTTP transport on the `$uniteller` instance from the previous example before registering orders, confirming payments, issuing refunds or retrieving results. A network operation without a configured transport throws a `ConfigurationException` before sending the request.

```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;

$factory = new HttpFactory();
$uniteller->withHttpTransport(new Client(), $factory, $factory);
```

### Registration result

All registration builders return a `PaymentRegistrationResult`, which extends `PaymentLink`. Use `getUrl()` or `go()` as before. If you did not set your own order ID, save the ID returned by `getOrderId()`. The result also exposes `getCode()`, `getNote()` and `isAlreadyRegistered()` (code `04`); code `00` indicates a successful new registration.

HTTP 200 only indicates that the server responded. A rejected registration throws `Tmconsulting\Uniteller\Exception\PaymentRegistrationException`. Read the two-digit code with `getRegistrationCode()` and the explanation with `getNote()`. For `01`, check the sales point configuration. A fiscal sales point needs `fiscalPaymentRegistration()` and a receipt even in test mode. Check the request format for `02` and the supplied data for `03`. A different `OrderID` or an invalid payment link triggers `InvalidResponseException`.

### Payment parameters without fiscalization

| Method | Sales point | Order identifier |
| --- | --- | --- |
| `payment()` | `Shop_IDP` accepts 1–64 Latin letters or digits, or two groups of 1–15 and 1–11 such characters separated by a hyphen | `Order_IDP` is required, up to 127 characters |
| `paymentRegistration()` | `UPID` accepts up to 16 UTF-8 characters | `OrderID` is optional, up to 64 characters |

Supply one return URL with `setUrlReturn()` or both `setUrlReturnOk()` and `setUrlReturnNo()`. The SDK accepts absolute HTTP(S) URLs up to 255 characters without Cyrillic characters. Pass the entire URL either unencoded or percent-encoded. For Cyrillic domains, use Punycode and POST registration.

- For a saved card, use `setCardId()` together with `setCustomerId()`. Uniteller reserves the customer ID `Nobody`.
- To pay from a linked account with `setTokenId()`, allow only SBP (code 13) in `PaymentTypeLimits`. The `sbpPayment()` and `sbpPaymentRegistration()` methods do this automatically.
- On the payment form, `setPhoneVerified()` also sets the outgoing `Phone` field. Sberbank terminals without 3DS require a phone number. For sales points using a currency other than RUB, call `setCurrency()`. The SDK cannot check these two requirements because it has no access to the sales point settings.

### Payment methods

Use `setPaymentType(PaymentType::T_PAY)` to calculate `PaymentTypeLimits` from the amount. Explicit limits set with `setPaymentTypeLimits()` take priority. Pass `null` to clear them and resume automatic calculation if a payment type is selected.

Pass amounts as strings with a decimal point and at most two fractional digits, such as `'100.50'`, or as integers. Both limits for each payment method must equal the full order amount. For an SBP payment of 100.50, use `setPaymentTypeLimits([13 => ['100.50', '100.50']])`. Update explicit limits whenever you change the amount.

| Request | Allowed codes in `PaymentTypeLimits` |
| --- | --- |
| Payment forms, including fiscal forms, and non-fiscal POST registration | 1 (card), 13 (SBP C2B), 14 (SberPay), 15 (T-Pay), 16 (SBP B2B), 18 (Yandex Split) |
| Fiscal POST registration with a receipt | 1, 13, 14, 16 |
| Fiscal POST registration with preauthorization | 13, 14, 16 |

Use `Tmconsulting\Uniteller\Parameter\Enum\PaymentType` for requests and `ResponsePaymentType` from the same namespace for `getPaymentType()` on orders and notifications. **Code 16 means SBP B2B in a request and Yandex Split in a response.** Code 3 (electronic money) is only valid in responses.

### Preauthorization and capture without fiscalization

`preAuthPayment()` builds a local link and `preAuthPaymentRegistration()` registers an order via POST. Both send `Preauth=1`. The `authorized` status indicates a hold on the funds. To capture the payment, use its RRN. Read it with `getBillNumber()` from a verified notification (request `CallbackFields::BILL_NUMBER` in advance) or from `results()`. A value of `1` in `SFields::NEED_CONFIRM` means the payment still requires confirmation.

Pass the RRN as a 12-digit string to preserve leading zeros. `confirm()` requires `Shop_ID` and `Login` of up to 64 characters each and an 80-character `Password`. Configure HTTP transport and submit the confirmation within five calendar days of successful preauthorization.

```php
$orders = $uniteller->confirm()
    ->setShopId($shopId)
    ->setLogin($login)
    ->setPassword($password)
    ->setBillNumber($rrn)
    ->process();
```

Omit `setSubtotal()` to capture the full remaining amount. For a smaller capture, Uniteller recommends cancelling the difference first, then confirming the balance. If you supply an amount or currency, check that the amount does not exceed the authorization and the currency matches it. The SDK does not fetch the original payment automatically.

`confirm()` parses CSV and returns an array of `Order` objects. A successful response means Uniteller accepted the confirmation. Wait for `paid` in a notification or in `results()`. After a timeout, check the status and `need_confirm` before retrying.

### Recurring payments

Enable recurring payments with Uniteller and obtain the cardholder's explicit consent to the payment terms. The merchant manages the schedule. Start with `recurrentStartPayment()` (GET) or `recurrentStartPaymentRegistration()` (POST). Keep the order ID of the successful parent payment. For POST, read the ID from the registration result with `getOrderId()`.

The parent payment and subsequent charge use different codes.

| Code | Parent payment with `setIsRecurrentStart()` | Subsequent charge with `setRecurrentType()` |
| --- | --- | --- |
| 1 | Default mode, also `true` | Unscheduled merchant-initiated transaction (MIT) |
| 2 | Unscheduled MIT or customer-initiated transaction (CIT) | Scheduled MIT |
| 3 | Scheduled MIT | CIT |

Pass `false` or `null` to clear the parent flag. Fiscal parent payments only support code 1. The SDK omits `RecurrentType` by default. Uniteller v1.43 rev. 48, table 13 on page 48, does not specify the position of this field in the signature. The SDK places it immediately before the password. Verify this order with a test shop before using an explicit type in production.

The following call submits a charge. Choose a new order ID and configure HTTP transport first.

```php
$orders = $uniteller->recurrentContinuePayment()
    ->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($newOrderId)
    ->setSubtotal('20.00')
    ->setParentOrderId($parentOrderId)
    ->process();
```

- If another sales point of the same company processed the parent payment, add `setParentShopId()`. For a self-service parent payment, select `setEndpoint(\Tmconsulting\Uniteller\Request\ApiEndpoints::RECURRENT_SELF_SERVICE)`.
- To charge a saved card, replace `setParentOrderId()` and `setParentShopId()` with both `setCustomerId()` and `setCardId()`. Use `setMerchantOrderId()` for an optional external order number of up to 256 characters.
- The SDK matches `OrderNumber` against the request and verifies each CSV row's signature using `OrderNumber`, `Total` and the password. A failed check raises `InvalidResponseException`. Check the payment status separately.
- For Uniteller error `28`, check the status with `results()` before retrying. If `getResponseCode() === 'F01'`, stop charging and initiate a new parent payment. Uniteller allows at most two unsuccessful attempts per day for a parent payment.

### Fiscal payments and receipts

Use `fiscalPayment()->setSubtotal($amount)->setReceipt($receipt)` for a local link or `fiscalPaymentRegistration()->setReceipt($receipt)` to register with Uniteller. Registration takes the amount from the receipt. If you also set a subtotal, the SDK checks it against the receipt total and omits it from the POST. See [fiscal_payment_post.php](example/fiscal_payment_post.php) for a complete `Receipt` example.

- The SDK checks that `lines[].sum` and `payments[].amount` each add up to `total` without rounding. Both lists need at least one entry. Check prices, quantities and taxes against the original order as well.
- Use `type=0` for `kind` 1–3 and a type from 1 to 16 for additional methods (`kind=4`). On the payment form, capture and refund, the supplied subtotal must equal the electronic part of the payment. Use `setSubtotal(0)` on `fiscalPayment()` when the entire amount is covered by additional methods.
- Item names can contain up to 128 characters. The Base64 receipt is limited to 29,999 characters. For online sales under fiscal data format 1.2, set `internet=1` and include a customer phone or email in `customer`. For marked goods, check the marking details and set `timezone` from 1 to 11. The SDK cannot determine cash register settings or applicable tax rules.
- For preauthorization, use `fiscalPreAuthPayment()` or `fiscalPreAuthPaymentWithAdvanceReceipt()`. For POST use `fiscalPreAuthPaymentRegistration()` with a positive RUB amount and omit `Receipt`. Supply the order ID, subtotal and receipt to `fiscalConfirm()`. Check `isSuccess()`, `getResult()` and `getErrorMessage()` on the result.

### Cancellations and refunds

This example requests a partial non-fiscal refund by order ID. Calling `process()` sends the request to Uniteller.

```php
$orders = $uniteller->cancel()
    ->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($orderId)
    ->setSubtotal('20.00')
    ->process();
```

**Omitting `setSubtotal()` requests a full cancellation.** A cancellation releases held funds before capture and requests a refund after capture. For a partial refund, use an amount from 0.01 to the remaining balance in the original currency. The SDK does not retrieve the balance automatically.

To cancel by RRN, replace `setOrderId()` with `setBillNumber($rrn)` and add `setLogin($login)`. Supply a string to keep leading zeros. The SDK signs requests by `OrderID` and sends login and password for `Billnumber`. SberPay supports cancellation only by `OrderID`. To specify a reason, pass `RVRReason::SHOP`, `CARDHOLDER` or `FRAUD` to `setRVRReason()`.

For a full `fiscalCancel()` refund with a receipt, send `Receipt` and omit the amount. For a partial refund with a receipt, supply the electronic part of the refund. Use `setSubtotal(0)` for additional methods alone. Without a receipt Uniteller requires the full original amount. A full SBP refund can initially return `Paid`. Wait for `Canceled` in a notification or a results query.

To cancel a preauthorization without an advance receipt, pass the full amount to `fiscalCancel()` and omit `Receipt`. The `fiscal_cancel.php` example is for a paid order with a receipt.

### Querying results

Both `results()` and `fiscalResults()` require `setShopId()`, `setLogin()` and `setPassword()`. Without an order ID or period Uniteller returns the last 24 hours. Specifying only `setOrderId()` requests the history of that order. When both filters are set, both apply. The result is a list of `Order` objects or `[]` when no records match. Read fiscal receipts with `getReceipts()`.

Use `setStart($from)` and `setEnd($to)` for creation dates or `setStartOfChange($from)` and `setEndOfChange($to)` for changes. Pass `DateTime` objects. Supply `true` as the second argument to both setters for minute precision. By default the range covers full calendar days including both dates. The maximum period is seven days. The change filter applies only to card payments and ignores `Success`.

Limit queries to one every five seconds. For a single sales point and IP, Uniteller permits one concurrent period query or up to five queries for a specific order. If a financial operation times out, check its status before retrying. For Uniteller errors in CSV, use `ErrorException::getErrorCode()` from `Tmconsulting\Uniteller\Exception`. An empty cancellation response or a different returned order number triggers `InvalidResponseException`.

### Payment result fields

To select response fields, pass an array of constants from `Tmconsulting\Uniteller\Parameter\Enum\SFields` to `results()->setSFields()`. For example, an SBP payment can use `[SFields::ORDER_NUMBER, SFields::STATUS, SFields::QRC_ID, SFields::TOKEN_IDP]`.

On an `Order`, `getTokenIdp()` returns `null` for a missing field and `''` for an empty token sent by Uniteller. Both `getSum()` and `getTotal()` preserve amounts as strings. The `toArray()` method omits null values.

`getDate()` and `getPacketDate()` return a `DateTime` in UTC or `null` for an empty or missing field. The SDK interprets incoming dates in PHP's default time zone. An invalid non-empty date stops response parsing with `InvalidResponseException`. In a refund row returned with `setPaymentsResults(3)`, both fields refer to the refund time.

`getEOrderData()` returns order details from the electronic payment system as an array, or `null` for an empty or missing field. For example, `ref=001, count=0` becomes `['ref' => '001', 'count' => '0']`. A pair missing its name or the `=` sign raises `InvalidResponseException` during response parsing.

### Authorization and refund statuses

Compare `$order->getStatus()` with the constants in `Tmconsulting\Uniteller\Order\Status`.

- `Status::PENDING` means the customer still needs to complete 3-D Secure verification. Payment is unconfirmed.
- `Status::REFUND` identifies a successful refund. With `setPaymentsResults(3)`, Uniteller returns the latest payment and a separate row for each successful refund under the same order number. This mode is unavailable for SBP payments.

`fiscalCancel()->process()` returns a `FiscalCancelResult`. Use `getCode()`, `getNote()`, `getStatus()`, `getBalance()` and `getReceipts()`; `getRawStatus()` preserves the original response value. A successful request code is not confirmation that the refund has completed, especially for asynchronous SBP refunds. Use `toArray()` if you need the previous response representation.

For order results, `getStatus()` returns a recognized SDK status or `null`; use `getRawStatus()` to inspect unfamiliar provider statuses. Unknown statuses remain in `toArray()` and must not be interpreted as successful payments. The callback handler rejects unrecognized statuses rather than applying a payment update.

## Uniteller notifications

Set the handler URL in the shop settings and select form-encoded POST. The SDK reads `$_POST` and verifies the notification signature and the separate receipt signature if a receipt is supplied. JSON notifications are not yet supported.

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

// Your application checks the order and saves its new status.
$applyPaymentUpdate($notification);

http_response_code(200);
echo 'OK';
```

Check that the notification belongs to your order and that the amount, when provided, matches what you expect. Uniteller may retry notifications, so processing the same notification again must not duplicate actions on the order. Return HTTP 200 only after processing succeeds.

When creating a payment, select the notification fields with `setCallbackFields()`. After duplicate names are removed, the list must fit in 29 characters including spaces. For example, pass `[CallbackFields::QRC_ID, CallbackFields::TOKEN_IDP]` for SBP. Import `CallbackFields` from `Tmconsulting\Uniteller\Parameter\Enum`.

| Uniteller field | Constant | Notification method | Value |
|---|---|---|---|
| `IssuerName` | `CallbackFields::ISSUER_NAME` | `getIssuerName()` | Name of the card issuer |
| `Token_IDP` | `CallbackFields::TOKEN_IDP` | `getTokenId()` | Token for the linked SBP account |
| `QrcId` | `CallbackFields::QRC_ID` | `getQrcId()` | QR code identifier assigned by NSPK |
| `OpkcID` | `CallbackFields::OPKC_ID` | `getOpkcID()` | SBP refund request identifier assigned by NSPK |

SBP refunds are asynchronous. Use `OpkcID` to match a notification to a refund request. To confirm that a full refund has completed, check the order status for `Status::CANCELLED`.

Each method returns `null` if the field is absent. If Uniteller sends an empty `Token_IDP`, the method returns `''`. The array and JSON representations preserve the original names and values of these fields, including the token. Avoid logging the entire notification.

## Logging and debugging

Pass a PSR-3 logger with `withLogger($logger)`. Debug mode is off by default. In regular logs, the SDK matches field names case-insensitively in XML, CSV, JSON, forms and URL query strings.

The SDK masks `Password`, `Token_IDP` and `bookingcom_pincode` even with `LoggingPolicy::maskPersonalData(false)`. By default it also hides personal data, including `Card_IDP` and `EWallet`, and entire receipts. Disabling personal data masking logs receipts without inspecting their contents. Keep secrets out of free text and URL paths.

To inspect signature calculation locally, pass a PSR-3 logger `$logger` to a separate SDK instance and enable debug mode.

```php
use Tmconsulting\Uniteller\Uniteller;

$debugUniteller = (new Uniteller())
    ->withLogger($logger)
    ->withDebug();
```

**Use test data only. Do not enable debug mode in production.** The `uniteller.signature.calculated` event logs the original inputs, including the shop password and, if supplied, the receipt and customer data, along with intermediate hashes and the final signature. Masking does not apply to this event. Do not send these entries to shared logs or support. Discard the debug instance when you are done.

## Migrating from the original package

Replace `tmconsulting/uniteller-php-sdk` with `i3bepb/uniteller-php-sdk` and migrate from `Client` to the `Uniteller` facade and its operation builders. Both packages use the `Tmconsulting\Uniteller` namespace, so install only one of them. See [UPGRADING.md](UPGRADING.md) for additional API changes.

## Examples

**Use a test shop and synthetic data only.** Registration, capture, refund and recurring charge demos require confirmation before they send anything to Uniteller. Check the amounts, order IDs and transaction numbers in the selected script before confirming.

Clone the `dev` branch and install the development dependencies. If you already have a checkout, start with `composer install` in the repository root. The `cp -n` command preserves an existing credentials file.

```sh
git clone --branch dev https://github.com/i3bepb/uniteller-php-sdk.git
cd uniteller-php-sdk
composer install
cp -n example/credentials.example.php example/credentials.php
```

In `example/credentials.php`, set `$shopId`, `$login` and `$password` for the test shop and provide test values for `$email` and `$phone`. Git ignores this file. [bootstrap.php](example/bootstrap.php) loads the settings and creates the SDK instance. Keep `$debug = false` to avoid displaying the password and customer data in the browser.

Start the local server from the repository root.

```sh
php -S localhost:8080 -t example
```

Open [http://localhost:8080/](http://localhost:8080/). GET payment examples build links locally. POST examples register an order with Uniteller after confirmation. The scripts generate and display a unique order ID. Set `$returnOk` and `$returnNo` to your test shop URLs. If you already have a credentials file, add the missing variables from the [template](example/credentials.example.php).

| Operation | Source code |
| --- | --- |
| Payment | [GET](example/payment_get.php) · [POST](example/payment_post.php) |
| Preauthorization | [GET](example/preauth_payment_get.php) · [POST](example/preauth_payment_post.php) |
| Payment with a fiscal receipt | [GET](example/fiscal_payment_get.php) · [POST](example/fiscal_payment_post.php) |
| Fiscal preauthorization without an advance receipt | [GET](example/fiscal_preauth_payment_get.php) · [POST](example/fiscal_preauth_payment_post.php) |
| Preauthorization with an advance receipt (GET only) | [GET](example/fiscal_preauth_payment_with_receipt_get.php) · [Standard POST registration](example/fiscal_preauth_payment_with_receipt_post.php) |
| First recurring payment | [GET](example/recurrent_start_payment_get.php) · [POST](example/recurrent_start_payment_post.php) |
| SBP payment | [GET](example/sbp_payment_get.php) · [POST](example/sbp_payment_post.php) |
| SBP payment with a fiscal receipt | [GET](example/sbp_fiscal_payment_get.php) · [POST](example/sbp_fiscal_payment_post.php) |
| Subsequent recurring payment | [recurrent_payment_continue.php](example/recurrent_payment_continue.php) |
| Capture a preauthorized payment | [confirm.php](example/confirm.php) · [With fiscal receipt](example/fiscal_confirm.php) |
| Cancel or refund a payment | [cancel.php](example/cancel.php) · [With fiscal receipt](example/fiscal_cancel.php) |
| Retrieve results | [results.php](example/results.php) · [With fiscal receipt](example/fiscal_results.php) |

Configure follow-up operations in `example/credentials.php`.

- For `confirm.php`, set `$preAuthBillNumber` to the RRN of a test preauthorization as a string. The example captures the full remaining amount.
- For `cancel.php`, supply `$cancelOrderId` and `$cancelSubtotal`. Use `'full'` for a full cancellation or a string such as `'20.00'` for a refund of 20.00.
- Set `$fiscalConfirmOrderId` to a 50.00 preauthorization for `fiscal_confirm.php`. For `fiscal_cancel.php`, set `$fiscalCancelOrderId` to a paid 50.00 order from `fiscal_payment_post.php`. Check the receipt items before refunding.
- Both results examples contact Uniteller when opened. Set `$resultsOrderId` to query one order or leave it empty for a 24-hour report.

For a subsequent charge, set `$recurrentParentOrderId` to the successful parent order ID and `$recurrentOrderId` to a new order ID in `example/credentials.php`. The example requests a charge of `20.00`. Before retrieving results, check the date range or order ID in the script.

[callback.php](example/callback.php) accepts POST notifications from Uniteller and verifies the signature. It has no link on the start page. In the shop settings, specify a handler URL that Uniteller can reach. A `localhost` URL is only accessible on your machine.

## Tests

Run the following commands from the repository root.

```sh
composer install
vendor/bin/phpunit
```

One test uses Xdebug to inspect an HTTP header. If Xdebug is unavailable, you can run the rest of the suite with:

```sh
vendor/bin/phpunit --filter '^(?!.*testGoSendsHeader)'
```

## Changelog

See the [changelog](CHANGELOG.md) for changes planned for the next release.

## Credits and license

The original SDK was authored by `roquie`. This fork retains the [MIT license](LICENSE) and the original copyright notice, `Copyright (c) 2022 SpaceTab.io`.
