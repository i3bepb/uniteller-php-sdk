# Changelog

## Unreleased

This is the first planned release of the redesigned `i3bepb/uniteller-php-sdk` fork. See [UPGRADING.md](UPGRADING.md) for examples and migration from the original client.

### Added

- Registration failures expose the two-digit Uniteller code and note through `PaymentRegistrationException`. Existing handlers for `OperationFailedException` still catch these failures.
- Outgoing fiscal receipts are checked for matching item, payment and electronic totals using exact decimal arithmetic. Payment method limits must cover the full order amount.
- Cancellation responses are checked for empty results and mismatched order numbers. Results queries validate calendar dates, period types and the seven-day limit.
- A `Uniteller` facade with operation builders for payment links, preauthorization, recurring payments, payment registration, results, confirmation and refunds. Supported fiscal and SBP variants are listed in the [README](README.md#supported-operations).
- Typed registration and fiscal cancellation results. Registration exposes the assigned order ID; fiscal cancellation exposes the status, balance and receipts without assuming that acceptance means completion.
- PSR-3 logging with masked data by default and opt-in request/response body logging. Signature debugging is for temporary use with test data only.
- CI tests on the latest patch versions of PHP 7.2 through 8.6; clean-install checks without an HTTP transport on the oldest and newest PHP lines in the matrix.

### Changed

- The examples generate unique order IDs. Follow-up operations use explicit test identifiers from the local credentials file. The fiscal refund example omits the subtotal for a full refund.
- The distribution excludes examples, tests and CI files. CI installs the archived package on the oldest and newest PHP lines.
- CSV logging, response codes and reflection helpers are compatible with PHP 8.4–8.6 deprecation rules. Tests use native reflection and the development environment requires Guzzle 7.19.1 or later in the 7.x series.
- The facade replaces the legacy `Client`. The `Tmconsulting\Uniteller` namespace is unchanged, so the original Composer package and this fork cannot be installed together.
- The SDK chooses the API wire format internally. Callbacks accept form POST notifications; JSON callbacks are not supported.
- An HTTP transport is optional for building local payment links and verifying callbacks. For requests to Uniteller, configure a PSR-18 client and PSR-17 factories.
- Order dates are parsed strictly. Invalid dates are rejected rather than silently corrected. Unknown statuses in API order results are available via `getRawStatus()`.
- Financial demo operations wait for an explicit confirmation; opening the page does not send the request.
