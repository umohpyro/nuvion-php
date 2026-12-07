# Security

## Reporting a vulnerability

Please do not open a public issue. Report it privately through GitHub: open the repository's **Security** tab and choose **Report a vulnerability**. You will get a reply within a few working days.

Include the version, what an attacker could do, and the steps to reproduce. Never include a real API key or webhook secret.

Problems in the Nuvion API itself go to Nuvion, not here.

## What the SDK does to protect you

- Sends only to `https://api.nuvion.dev` or `https://api.nuvion.co`, checks the TLS certificate, and does not follow redirects, so the key cannot be sent to another host.
- Keeps the API key out of `var_dump`, `print_r`, `var_export` and `(array)` casts, and refuses to be serialized. On PHP 8.2 or later the key and webhook secret are also left out of stack traces; on PHP 8.1, set `zend.exception_ignore_args = On`.
- Refuses a key or API version with spaces or line breaks, so neither can add a header.
- Never retries a request that creates something, so a payment is never sent twice by the SDK.
- Verifies webhooks over the raw body in constant time and rejects old timestamps.
- Logs nothing.

## Supported versions

Until 1.0, only the latest release gets fixes.
