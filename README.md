# Nuvion for PHP

> **Status: 0.4.0, an early release.** It covers the same API as the Node and Python SDKs. Every call is unit tested, and all of those up to 0.3 except the Interac funding session (create and update) have been run against the Nuvion sandbox. It is an **unofficial** project and is not endorsed by Nuvion. The writes new in 0.4.0 (cards and the rest) are unit tested but were run against the sandbox with the Node SDK, not this one; creating a card funding account and a successful submission for review have not been run at all.

PHP client for the Nuvion API. It covers the same API as the other Nuvion SDKs, with the conventions of PHP developers.

## Package

- **Name:** [`umohpyro/nuvion`](https://packagist.org/packages/umohpyro/nuvion) on Packagist
- **Runtime:** PHP 8.1 or later, with only `json` and `hash` (and `openssl` for HTTPS, which every host that reaches the web has). No Composer dependencies, so it runs on shared hosting and can be bundled inside a WordPress plugin.
- **HTTP:** the default transport uses PHP streams, so curl is not needed. To use your framework's client (WordPress's HTTP API, Guzzle, Symfony), pass `new Nuvion\Transport\Psr18Transport($psrClient, $requestFactory, $streamFactory)` as `transport` (this needs `psr/http-client` and `psr/http-factory`; turn redirects off in that client), or implement the one-method `Nuvion\Transport\Transport` interface.
- **Install:** `composer require umohpyro/nuvion`

## Use

```php
use Nuvion\Client;
use Nuvion\Exception\ApiException;

$nuvion = new Client([
    'api_key' => getenv('NUVION_API_KEY'),   // a secret key; a publishable key is refused
    'environment' => 'sandbox',              // required: 'sandbox' or 'production'
]);

// Collect £25.00 by open banking: send the customer to checkout_url.
$session = $nuvion->fundingSessions->create([
    'account_id' => $accountId,
    'amount' => 2500,                        // integer, smallest unit; a float is refused before sending
    'currency' => 'GBP',
    'country_code' => 'GB',
    'funding_type' => 'open-banking',
    'redirect_url' => 'https://shop.example/return',
    'unique_reference' => 'order-' . $orderId,   // one per order: a reused reference is refused
    'narration' => 'Order ' . $orderId,
]);
header('Location: ' . $session['checkout_url']);

// Later: read it back rather than trusting the redirect.
$status = $nuvion->fundingSessions->get($session['id'])['status'];   // awaiting_user, processing, pending_settlement, settled, failed, expired, cancelled

// Every page of inflows.
foreach ($nuvion->transfers->all(['type' => 'inflow']) as $inflow) {
    // ...
}
```

The customer comes back to `redirect_url` after paying, and also after pressing Cancel or a failed attempt, so the return page cannot assume the payment went through. Read the session with `fundingSessions->get` and act on its `status`: `settled` is paid, `processing` and `pending_settlement` are still on their way, and `awaiting_user`, `failed`, `expired` and `cancelled` are not paid.

### Sending money

```php
use Nuvion\Exception\TransferOutcomeUnknownException;
use Nuvion\Exception\TransferReferenceConflictException;

// Save the reference with the payment before calling: it is what stops a resend from paying twice.
$reference = 'payout-' . $payoutId;
try {
    $transfer = $nuvion->transfers->send([
        'account_id' => $accountId,
        'counterparty_id' => $counterpartyId,
        'payment_detail_id' => $paymentDetailId,
        'amount' => 100,                     // 1.00 GBP
        'currency' => 'GBP',
        'payment_type' => 'book-transfer',   // or bank-transfer, momo-transfer, stablecoin-transfer, wallet-transfer
        'narration' => 'Payout ' . $payoutId,
        'unique_reference' => $reference,
    ]);
    $status = $transfer['status'];           // it may already have failed: check it
} catch (TransferOutcomeUnknownException $e) {
    // Nuvion never answered and no transfer has the reference yet: check again later, never send with a new reference.
} catch (TransferReferenceConflictException $e) {
    // The reference already pays something else ($e->transfer).
}
```

`send()` sends again with the same `unique_reference` when the answer is lost (no answer, a timeout, a 429 or a 5xx), up to 3 times with backoff. Nuvion refuses a second transfer with a reference it has seen, so this cannot pay twice. When Nuvion says the reference is taken, `send()` returns the transfer that has it if the account, amount, currency and payment type match. Any other refusal is thrown as it came. `create()` sends once and leaves all of that to you.

Errors are `ApiException`, or one of its subclasses so each case can be caught on its own: `AuthenticationException` (401), `PermissionException` (403), `NotFoundException` (404), `DuplicateException` (409), `InvalidRequestException` (400, 422), `RateLimitException` (429) and `ServerException` (5xx). Each carries `httpStatus`, Nuvion's `type`, the fields it objected to (`validations`) and the `requestId` to quote to Nuvion support. `isOutcomeUnknown()` (408, 429, 5xx) means Nuvion may have acted: look the record up before creating it again.

### Webhooks

```php
use Nuvion\Webhook;
use Nuvion\Exception\SignatureVerificationException;

try {
    $event = Webhook::constructEvent(
        file_get_contents('php://input'),    // the raw body, never re-encoded JSON
        getallheaders(),
        getenv('NUVION_WEBHOOK_SECRET'),     // the whole secret, including nv_wsk_
    );
} catch (SignatureVerificationException $e) {
    http_response_code(400);
    exit;
}
// A valid signature proves the sender, not that the event is current: fetch the record before acting.
$record = $nuvion->retrieveEventRecord($event);   // the transfer, funding session, account, account details or entity
```

## What it covers

| Area | Methods |
|---|---|
| Accounts | `create` (the result is under `account`), `get`, `list`, `all`, `update`, `delete`, `statements` |
| Account details | `create` (the result is under `account_details`), `get`, `list`, `all` |
| Counterparties | `create`, `get`, `list`, `all`, `update`, `deactivate`, `paymentDetails`, `allPaymentDetails` |
| Payment details | `create`, `get`, `update` |
| FX quotes | `create`, `get` |
| Transfers | `send`, `create`, `get`, `list`, `all` |
| Funding sessions | `create`, `get`, `list`, `all`, `update` (Interac; not yet exercised in the sandbox) |
| Entities | `get`, `list`, `all`, `createIndividual`, `updateIndividual`, `createBusiness`, `updateBusiness`, `onboardingProgress`, `submitForReview` |
| Bank codes | `get` by country |
| Business categories | `list` |
| Cards | `createDisposable`, `createVirtual`, `creationFee`, `list`, `all`, `get`, `transactions`, `allTransactions`, `freeze`, `unfreeze`, `reassign`, `delete` |
| Card funding account (beta, sandbox only) | `create`, `update` |
| Requests for information (`rfis`) | `get` `list` `all` `respond` |
| KYC documents (`documents`) | `upload` |
| Webhook endpoints | `create`, `get`, `list`, `all`, `update`, `delete` (`entity_id` goes in its body), `test`, `logs`, `allLogs` |
| Webhook events | `Webhook::constructEvent`, `Webhook::verify`, `$nuvion->retrieveEventRecord($event)` |

Creating a counterparty is not deduplicated by Nuvion, so it is sent once: after a failure with no answer, check the list before creating another.

Run the tests with `composer install` then `composer test`, and the static analysis with `composer analyse`. With a sandbox key in `NUVION_API_KEY`, `php scripts/smoke.php` runs every call against the sandbox (it sends three 1.00 GBP book transfers between the entity's own accounts), and `php scripts/readme-examples.php` runs the examples above. See [SECURITY.md](https://github.com/umohpyro/nuvion-php/blob/main/SECURITY.md) to report a vulnerability and [CHANGELOG.md](https://github.com/umohpyro/nuvion-php/blob/main/CHANGELOG.md) for changes.

## Notes

- This is the foundation for a WooCommerce and WordPress plugin, and for Laravel and WHMCS integrations.
- Webhook verification uses `hash_hmac` and `hash_equals` over the raw body.
- The API key is hidden from `var_dump`, `print_r`, `var_export` and `(array)` casts, a client cannot be serialized, and on PHP 8.2 or later the key and webhook secret are left out of stack traces. On PHP 8.1, set `zend.exception_ignore_args = On` (the production default) so they stay out of error logs.

## Not covered yet

Payment intents and refunds, and capital.

Creating a card debits a fee and Nuvion does not deduplicate it, so it is sent once. The card lists answer `{ cards, pagination }` and `{ payments, pagination }`, not the usual `data` and `meta`. In the sandbox, the second page of the card list comes back empty, so `all` asks for 100 cards a page: beyond 100, filter by `account_id`. After a failure, list the account's cards before you try again.

## The rules every Nuvion SDK follows

These come from the [Nuvion docs](https://docs.nuvion.co) and from testing against the sandbox. They keep the SDKs consistent, so what you learn in one carries to the others.

1. **Environment is explicit.** The sandbox host is `https://api.nuvion.dev` and production is `https://api.nuvion.co`. Both use keys that start with `nv_live_`, so the key does not say which one it is for. There is no default environment.
2. **Secret keys only.** Requests send `Authorization: Bearer <secret key>`. A publishable key (`_pk_`) is refused by the API with `401 error_auth_credentials_invalid`, so the SDK rejects it before sending and says why.
3. **Amounts are integers** in the smallest currency unit. `10000` is 100.00 in a two-decimal currency. Never a float.
4. **One response shape.** Responses carry `status`, `message` and `data`. List calls return records under `data.data` and cursors under `data.meta.pagination`, with `limit` from 1 to 100 (default 20).
5. **One error shape.** An API error becomes a typed error holding the HTTP status, `type` (such as `error_transfer_insufficient_funds`), `message`, any `validations`, and the `x-request-id` response header, so a failed call can be traced with Nuvion.
6. **Money never moves twice.** The SDK never retries a request that creates a transfer or funding session. Reads and rate limit responses may be retried with backoff. A transfer's `unique_reference` is the only idempotency control, and reusing one returns `409 error_duplicate_resource`. Creating counterparties is not deduplicated, so a retry would create a second one.
7. **Child entities.** Pass `entity_id` to act for a direct child: in the query string for reads and in the body for writes.
8. **Versions are optional.** Without an `X-API-Version` header, requests use the latest version (`2026-02-06` today). The SDK lets callers pin one.
9. **Webhooks are verified on the raw body.** Nuvion signs `{timestamp}.{raw body}` with HMAC-SHA256, using the whole secret including its `nv_wsk_` prefix. The digest is lowercase hex in `x-nuvion-event-signature`, with no prefix, and the timestamp is the exact `x-nuvion-event-timestamp` string. Comparison is constant time, and old timestamps are rejected within a tolerance the caller can set. A valid signature proves the sender, not that the event is current, so the SDK also offers a helper to fetch the record before acting.
10. **Nothing secret in logs.** Keys, webhook secrets and card numbers are never logged or put in error messages.
11. **Everything is tested against the sandbox**, and every example in the README is run.

## Other Nuvion SDKs and tools

| SDK | Language | Package |
|---|---|---|
| [`nuvion-node`](https://github.com/umohpyro/nuvion-node) | TypeScript and JavaScript (Node.js) | [`@umohpyro/nuvion`](https://www.npmjs.com/package/@umohpyro/nuvion) on npm: `npm install @umohpyro/nuvion` |
| [`nuvion-python`](https://github.com/umohpyro/nuvion-python) | Python (sync and async) | [`umohpyro-nuvion`](https://pypi.org/project/umohpyro-nuvion/) on PyPI: `pip install umohpyro-nuvion`, with a [live example](https://nuvion-python.umoh.name.ng) |
| [`nuvion-go`](https://github.com/umohpyro/nuvion-go) | Go | [`nuvion-go`](https://pkg.go.dev/github.com/umohpyro/nuvion-go): `go get github.com/umohpyro/nuvion-go`, with a [live example](https://nuvion-go.umoh.name.ng) |
| [`nuvion-rust`](https://github.com/umohpyro/nuvion-rust) | Rust | [`nuvion-unofficial`](https://crates.io/crates/nuvion-unofficial) on crates.io: `cargo add nuvion-unofficial`, with a [live example](https://nuvion-rust.umoh.name.ng) |

Using Laravel? [`umohpyro/nuvion-laravel`](https://github.com/umohpyro/nuvion-laravel) builds open banking and bank transfer payments with verified webhooks on this SDK: `composer require umohpyro/nuvion-laravel`.

Also: the [corridor tester](https://corridors.umoh.name.ng), which runs each rail in the sandbox and shows every request and response, and the [Nuvion documentation](https://docs.nuvion.co).

## Plan

- [x] Write the typed client core: auth, environments, errors, request IDs, pagination, retries for reads
- [x] The collection calls the WordPress plugin needs, checked against the sandbox (Interac still to run)
- [x] Webhook verification, with a test vector computed independently
- [x] A changelog
- [x] Publish version 0.1.0
- [x] The rest of the first release endpoints, and `transfers->send()`, each checked against the sandbox (0.2.0)
- [x] Webhook tests built from real signed events

## Disclaimer

This is an independent project and not an official Nuvion product. Versions before 1.0 may change. Try it in the sandbox before you use it with production money. It is released under the [MIT licence](https://github.com/umohpyro/nuvion-php/blob/main/LICENSE).
