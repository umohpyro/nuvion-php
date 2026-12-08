# Changelog

All notable changes are listed here. The project follows [semantic versioning](https://semver.org).

## Unreleased

- `transfers->send()`: sends a transfer at most once and finds out what happened when the answer is lost. It sends again with the same `unique_reference` on no answer, a timeout, a 429 or a 5xx, returns the existing transfer on a 409 when it is the same payment, and throws `TransferReferenceConflictException` or `TransferOutcomeUnknownException` otherwise. Run against the Nuvion sandbox, including a lost first answer.
- `transfers->create()`, sent once and never retried.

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
