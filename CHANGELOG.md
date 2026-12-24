# Changelog

All notable changes are listed here. The project follows [semantic versioning](https://semver.org).

## 0.4.0 - 2026-12-24

- Add cards, the card funding account (beta) and business categories.
- Add `accounts->delete`, `counterparties->deactivate`, `counterparties->paymentDetails`, `entities->onboardingProgress`, `entities->submitForReview` and `webhooks->test`.

## 0.3.0 - 2026-12-24

- Zelle and Alipay payouts: the `wallet-transfer` payment type and payment method.
- Requests for information: list, get and respond.
- KYC document upload (`POST /documents`), which answering a document request needs.

## 0.2.0 - 2026-12-08

The PHP SDK now covers the same API as the Node and Python SDKs.

- `transfers->send()`: sends a transfer at most once and finds out what happened when the answer is lost. It sends again with the same `unique_reference` on no answer, a timeout, a 429 or a 5xx, returns the existing transfer on a 409 when it is the same payment, and throws `TransferReferenceConflictException` or `TransferOutcomeUnknownException` otherwise. Run against the Nuvion sandbox, including a lost first answer.
- `transfers->create()`, sent once and never retried.
- Counterparties (`create`, `get`, `list`, `all`, `update`) and payment details (`create`, `get`, `update`), so a transfer's `counterparty_id` and `payment_detail_id` can be made with the SDK.
- FX quotes (`create`, `get`).
- Accounts `create`, `update` and `statements`.
- Entities (`get`, `list`, `all`, and `create` and `update` for individuals and businesses) and bank codes by country.
- Webhook delivery logs (`logs`, `allLogs`).
- `$nuvion->retrieveEventRecord($event)`, which fetches the record a verified webhook event is about.
- All of the above run against the Nuvion sandbox, with `scripts/smoke.php` (every call) and `scripts/readme-examples.php` (every README example).
- Webhook verification is now also tested with real signed sandbox deliveries.

## 0.1.0 - 2026-12-07

First release, under the MIT licence.

- Client for the Nuvion sandbox and production, with secret keys only, an optional API version, and typed errors that carry Nuvion's request id.
- Reads retry on 408, 429, 5xx and network failures with backoff and jitter; writes are sent once.
- Funding sessions, account details, accounts, transfers (reading only) and webhook endpoints, with `all()` to walk every page.
- Webhook signature verification.
- An error class for each kind of failure (authentication, permission, not found, duplicate, invalid request, rate limit, server), all extending `ApiException`.
- `Psr18Transport`, to send through Guzzle, Symfony HttpClient or any PSR-18 client.
- The API key and webhook secret are kept out of dumps and stack traces.
- Tested on PHP 8.1 to 8.4, checked with PHPStan level 8, and run against the Nuvion sandbox except the Interac funding session (create and update).
