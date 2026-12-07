# Changelog

All notable changes are listed here. The project follows [semantic versioning](https://semver.org).

## Unreleased

First version, not yet published. Released under the MIT licence.

- Client for the Nuvion sandbox and production, with secret keys only, an optional API version, and typed errors that carry Nuvion's request id.
- Reads retry on 408, 429, 5xx and network failures with backoff and jitter; writes are sent once.
- Funding sessions, account details, accounts, transfers (reading only) and webhook endpoints, with `all()` to walk every page.
- Webhook signature verification.
- An error class for each kind of failure (authentication, permission, not found, duplicate, invalid request, rate limit, server), all extending `ApiException`.
- `Psr18Transport`, to send through Guzzle, Symfony HttpClient or any PSR-18 client.
- The API key and webhook secret are kept out of dumps and stack traces.
- Tested on PHP 8.1 to 8.4, checked with PHPStan level 8, and run against the Nuvion sandbox except the Interac funding session.
