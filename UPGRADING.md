# Upgrading Uniteller PHP SDK

## Wire format is chosen by the SDK

Remove calls to `setFormat()` and `setCallbackFormat()` from built-in operation builders. The SDK chooses the protocol format per operation and continues to return the same SDK result objects. Payment notifications still use form POST. JSON callbacks are not handled by this version.

Remove `setHeader()`, `setHeader1()`, `setDelimiter()`, `setOpenDelimiter()`, `setCloseDelimiter()`, `setRowDelimiter()` and `setZipFlag()` from results builders. These settings describe how Uniteller serializes the response, not which order data to return. You can still use filters and `setSFields()` to select order data.

To change how logs look, pass a PSR-3 logger with your preferred output formatter via `withLogger($logger)`. For example, a Monolog handler can use `JsonFormatter` to write JSON log records. This does not change the requests sent to Uniteller or the SDK's masking rules.
