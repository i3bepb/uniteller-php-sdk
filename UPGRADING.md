# Migrating from Client to Uniteller

This guide compares the legacy `Client` API in `master` with the `Uniteller` facade in `dev`. If you already use operation builders from an earlier development revision, see [Response formats and logging](#response-formats-and-logging).

## 1. Check your Composer dependency

Check the package name in your application's `composer.json`. Both implementations use the `Tmconsulting\Uniteller` namespace, so install only one at a time.

- If you require `tmconsulting/uniteller-php-sdk`, remove that requirement with `composer remove --no-update tmconsulting/uniteller-php-sdk` before adding the fork.
- If you already require `i3bepb/uniteller-php-sdk` from `master`, keep the package name and change the version constraint.

To use the development branch, run these commands in the application directory. Skip the first command if this repository is already configured.

```sh
composer config repositories.uniteller vcs https://github.com/i3bepb/uniteller-php-sdk.git
composer require 'i3bepb/uniteller-php-sdk:dev-dev' guzzlehttp/guzzle
```

Once you select a published release, replace `dev-dev` with its version constraint. Check the [PHP and extension requirements](README.md#installation) and review the resulting lock file. Guzzle supplies the HTTP client and PSR-17 factories used below. You can use other PSR-18 and PSR-17 implementations. Omit Guzzle from the installation command if you only build local payment links and process callbacks; transport implementations are optional dependencies.

## 2. Configure the SDK

The snippets assume Composer's autoloader is loaded. Supply shop credentials from application configuration. The payment, results and refund examples are independent operations. Run them with test data only.

**Before** — the client stored credentials and created its HTTP adapter on demand.

```php
use Tmconsulting\Uniteller\Client;

$client = (new Client())
    ->setBaseUri('https://wpay.uniteller.ru')
    ->setShopId($shopId)
    ->setLogin($login)
    ->setPassword($password);
```

**After** — configure the transport once and supply credentials on each operation builder.

```php
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Psr7\HttpFactory;
use Tmconsulting\Uniteller\Uniteller;

$factory = new HttpFactory();
$sdk = (new Uniteller())->withHttpTransport(new HttpClient(), $factory, $factory);
```

`withHttpTransport()` accepts a PSR-18 client, a PSR-17 request factory and a PSR-17 stream factory, in that order. Configure it before making API requests. Building a local payment link and verifying a callback do not need a transport.

The facade selects the operation endpoint. Remove the global `setBaseUri()` call. If you used custom routing, review it separately. The builder's `setEndpoint()` accepts only values from `Request\ApiEndpoints`.

Move application defaults out of `setOptions()` and apply them to each fresh builder. Replace `setHttpManager()` with `withHttpTransport()`. Review custom `register*()` overrides individually. The facade's `set()` configures container bindings and has no direct mapping for legacy request or signature objects.

## 3. Map legacy calls to builders

Call the facade method without arguments, set the operation parameters, then call `process()` once. A builder holds parameters for one operation. For a second request, obtain a fresh builder from the facade.

| Legacy call | Current builder | Result of `process()` |
| --- | --- | --- |
| `payment($parameters)` | `payment()` | `PaymentLink` |
| `$builder->usePreAuth()` followed by payment | `preAuthPayment()` | `PaymentLink` |
| `$builder->useRecurrentPayment()` followed by payment | `recurrentStartPayment()` | `PaymentLink` |
| `recurrent($parameters)` | `recurrentContinuePayment()` or `recurrent()` | `Order[]` |
| `results($parameters)` | `results()` | `Order[]` |
| `cancel($parameters)` | `cancel()` | `Order[]` |
| `confirm($parameters)` (previously unimplemented) | `confirm()` | `Order[]` |
| `verifyCallbackRequest($params)` | `callback()` | `CallbackOrder` or an exception |

The legacy `card()` method threw `NotImplementedException`. There is no `card()` method on the new facade. See [supported operations](README.md#supported-operations) for fiscal and SBP variants.

| Legacy setter or array key | Current setter |
| --- | --- |
| `setShopIdp()`, `Shop_IDP` | `setShopId()` |
| `setOrderIdp()`, `Order_IDP` | `setOrderId()` |
| `setSubtotalP()`, `Subtotal_P` | `setSubtotal()` |
| `setCustomerIdp()`, `Customer_IDP` | `setCustomerId()` |
| `setCardIdp()`, `Card_IDP` | `setCardId()` |
| `setParentOrderIdp()`, `Parent_Order_IDP` | `setParentOrderId()` |
| `setParentShopIdp()`, `Parent_Shop_IDP` | `setParentShopId()` |
| `ShopOrderNumber` in results | `setOrderId()` |
| `Billnumber` in cancellation or confirmation | `setBillNumber()` |
| `setSelectFields()`, `S_FIELDS` | `setSFields()` with values from `Parameter\Enum\SFields` |

Update imports under `Tmconsulting\Uniteller`. `Currency`, `MeanType` and `EMoneyType` moved from `Payment` to `Parameter\Enum`. `Cancel\RVRReason` also moved to `Parameter\Enum`. `Payment\Type` moved to `Builder\Enum\Type`.

For outgoing `PaymentTypeLimits`, use `Parameter\Enum\PaymentType::forLimits()` to list the supported codes for standard payments. The legacy `PaymentType::E_MONEY` constant remains available, but code 3 is rejected in limits. Compare the integer returned by `getPaymentType()` with `Parameter\Enum\ResponsePaymentType` constants. See [payment methods](README.md#payment-methods) for fiscal registration restrictions and the two meanings of code 16.

For CSV and XML order results, `getPaymentType()` returns `null` when the field is missing or empty. The SDK accepts leading zeros, so `01` becomes `1`. A malformed or unknown code such as `13x`, `0` or `18` causes `InvalidResponseException` for the whole response. In notifications, omitting `PaymentType` is allowed, but sending an empty field still triggers a 400 error.

When upgrading an earlier development revision, update any explicit `PaymentTypeLimits` to use the full amount twice for each method. Supply non-empty receipt lines and payments with matching totals. For mixed payments, check the [electronic subtotal rules](README.md#fiscal-payments-and-receipts). Handle registration failures through `PaymentRegistrationException::getRegistrationCode()` and `getNote()`. Catching the parent `OperationFailedException` still works.

## 4. Create a payment link

Use a unique merchant order ID and pass the amount as a decimal string. Supply your application's success and failure URLs.

**Before**

```php
$url = $client->payment([
    'Order_IDP' => $orderId,
    'Subtotal_P' => '100.50',
    'URL_RETURN_OK' => $successUrl,
    'URL_RETURN_NO' => $failureUrl,
])->getUri();
```

**After**

```php
$link = $sdk->payment()
    ->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($orderId)
    ->setSubtotal('100.50')
    ->setUrlReturnOk($successUrl)
    ->setUrlReturnNo($failureUrl)
    ->process();

$url = $link->getUrl();
```

Replace `Payment\UriInterface` type hints with `Payment\PaymentLink`. The link still supports `go()` to send a redirect header. Use `payment()` for local signing or `paymentRegistration()` to register an order via HTTP POST. Confirm payment through a verified notification or a results query before fulfilling the order.

Review the [payment parameter limits](README.md#payment-parameters-without-fiscalization) before upgrading. In particular, pass a customer ID with a saved card and limit linked-account payments to SBP. Select only the callback fields you need. Their names and separating spaces must fit in 29 characters after deduplication.

For [preauthorization and capture](README.md#preauthorization-and-capture-without-fiscalization), `confirm()` now checks the 12-digit RRN, the 80-character password and the 64-character limits on login and shop ID. Keep the RRN as a string to preserve leading zeros. If you match request URLs, the confirmation endpoint now includes the trailing slash in `/confirm/`.

## 5. Query results and handle refunds

**Before** — filter by the merchant order ID.

```php
$orders = $client->results(['ShopOrderNumber' => $orderId]);
```

**After**

```php
use Tmconsulting\Uniteller\Parameter\Enum\SFields;

$orders = $sdk->results()
    ->setShopId($shopId)
    ->setLogin($login)
    ->setPassword($password)
    ->setOrderId($orderId)
    ->setSFields([SFields::ORDER_NUMBER, SFields::BILL_NUMBER, SFields::STATUS])
    ->process();
```

The results builder's `process()` returns a list even for a single order. Iterate over it and read `getOrderNumber()`, `getBillNumber()` and `getStatus()`. An empty selection returns `[]`.

Use only one [date range](README.md#querying-results) at a time and split reports longer than seven days. Setting a date again without the time flag clears previous hour and minute fields. Update URL matchers for the trailing slash on `/results/` and `/unblock/`. Cancellation fixtures must contain a result and, when present, an order number matching the request.

Compare statuses with the constants in `Tmconsulting\Uniteller\Order\Status`. With `setPaymentsResults(3)`, successful refunds have separate rows with `Status::REFUND`. This mode is unavailable for SBP payments. Avoid indexing these rows by order number alone. `Status::PENDING` means 3-D Secure verification is pending.

For [recurring payments](README.md#recurring-payments), supply either the parent order ID or the saved card and customer IDs together. Remove any `setCustomerId()` call that accompanied `setParentOrderId()`. The default endpoint now ends in `/recurrent/`. The SDK verifies each CSV signature and checks that the returned order ID matches the request. Update unsigned test fixtures to include `OrderNumber`, `Total` and `Signature`.

If you read `getSignature()` on legacy recurring payment results, remove that call. The current `Order\Order` has no such getter. The signature on `Order\CallbackOrder` belongs to the incoming notification.

**Before** — partial refund by Uniteller reference (RRN).

```php
$refunds = $client->cancel(['Billnumber' => $rrn, 'Subtotal_P' => '20.00']);
```

**After** — keep the RRN as a string to preserve leading zeros.

```php
$refunds = $sdk->cancel()
    ->setShopId($shopId)
    ->setLogin($login)
    ->setPassword($password)
    ->setBillNumber($rrn)
    ->setSubtotal('20.00')
    ->process();
```

For `cancel()`, choose exactly one identifier. The RRN path requires a login. To cancel by merchant order ID instead, replace `setBillNumber($rrn)` with `setOrderId($orderId)` and omit `setLogin()`. The SDK signs that request. **Omitting `setSubtotal()` requests a full cancellation or refund.** Fiscal cancellations have separate receipt and amount rules. See [the fiscal cancellation example](example/fiscal_cancel.php).

For the redesigned fiscal builder, replace direct access such as `$result['Code']` with `$result->getCode()`. `FiscalCancelResult` also provides `getStatus()`, `getRawStatus()`, `getBalance()`, `getNote()` and `getReceipts()`. Call `toArray()` when migrating code that needs the previous array. A successful request code alone does not establish that an asynchronous refund has finished.

## 6. Migrate the notification handler

**Before** — `verifyCallbackRequest()` returned a boolean for the supplied array.

```php
$valid = $client->verifyCallbackRequest($_POST);
```

**After** — the handler reads the original form POST from `$_POST` and checks the HTTP method. It verifies the notification signature and, if a receipt is present, its separate signature. JSON callbacks are unsupported.

```php
use Tmconsulting\Uniteller\Exception\UnitellerRuntimeException;
use Tmconsulting\Uniteller\Uniteller;

try {
    $notification = (new Uniteller())->callback()
        ->setPassword($password)
        ->process();
} catch (UnitellerRuntimeException $e) {
    $code = $e->getCode();
    http_response_code(in_array($code, [400, 403, 405], true) ? $code : 500);
    exit;
}

$applyPaymentUpdate($notification);
http_response_code(200);
echo 'OK';
```

Supply `$applyPaymentUpdate` in your application. It receives an `Order\CallbackOrder`. Use `getOrderId()` to match the merchant order, check the amount when present and apply the verified status idempotently. Stop processing on failure. Acknowledge only after the update succeeds.

If a framework handles the request, ensure the original form fields are available in `$_POST`. The callback's `process()` method takes no arguments.

## 7. Review exception handling

The SDK exception classes below are relative to `Tmconsulting\Uniteller\Exception`. Replace catches that relied on the legacy `Http\Client\Exception\HttpException` base class.

| Condition | What to handle |
| --- | --- |
| Missing or invalid builder input | `Parameter\RequiredParameterException` or `Parameter\NotValidParameterException` |
| Uniteller reports an error, including `ERROR:` in results | `ErrorException` or a specific subclass such as `AuthenticationException` |
| HTTP 4xx or 5xx | `RequestException` or `ServerErrorException`, respectively |
| Failure in the PSR-18 client | `Psr\Http\Client\ClientExceptionInterface` |
| Malformed results response | `InvalidResponseException`, a subclass of `UnitellerRuntimeException` |
| Rejected callback | `UnitellerRuntimeException` as shown above |

Catch specific SDK errors before `UnitellerException`. This base class exposes `getRequest()` and `getResponse()` and also implements the PSR-18 request exception interface. Keep raw HTTP bodies out of logs. A failed request does not establish whether a charge or refund took effect. Check the result before retrying.

When parsing `Date` and `PacketDate`, the SDK accepts `d.m.Y H:i:s`, `d-m-Y H:i:s`, `Y-m-d H:i:s` and `Y.m.d H:i:s` in PHP's default time zone and returns UTC. Empty values clear the field. Invalid dates such as `31.04.2025 12:00:00` now raise `InvalidResponseException` during parsing. Catch it around `process()` or the direct setter call.

## Response formats and logging

If you used earlier builder revisions, remove `setFormat()` and `setCallbackFormat()`. The SDK selects the wire format for each operation. The standard `results()` and `cancel()` paths now parse CSV internally and still return arrays of `Order\Order` objects.

Remove `setHeader()`, `setHeader1()`, `setDelimiter()`, `setOpenDelimiter()`, `setCloseDelimiter()`, `setRowDelimiter()` and `setZipFlag()` from results builders. Keep selection filters and `setSFields()`.

If you use `XmlOrderResponseParser` directly, check for `null` on missing fields, including `getReceipts()` and `getGdsPaymentPurposeId()`. Earlier revisions supplied defaults such as `[]`, `0` or `''`. As in CSV, `Order::toArray()` omits nulls, and `getSum()` preserves the original decimal string, including trailing zeros. The XML parser accepts either `loanid` or `loan_id` for `LoanID` and rejects duplicate or nested values for recognized fields.

Pass a PSR-3 logger to `withLogger($logger)`. A formatter such as Monolog's `JsonFormatter` changes the log output independently of Uniteller's wire format and the SDK's masking rules. Keep signature debugging disabled in production. See [logging and debugging](README.md#logging-and-debugging).
