<?php

declare(strict_types=1);

namespace Nuvion;

use Nuvion\Exception\ApiException;
use Nuvion\Exception\AuthenticationException;
use Nuvion\Exception\ConnectionException;
use Nuvion\Exception\DuplicateException;
use Nuvion\Exception\NotFoundException;
use Nuvion\Exception\PermissionException;
use Nuvion\Exception\RateLimitException;
use Nuvion\Exception\ServerException;
use Nuvion\Exception\InvalidRequestException;
use Nuvion\Resource\AccountDetails;
use Nuvion\Resource\Accounts;
use Nuvion\Resource\FundingSessions;
use Nuvion\Resource\Transfers;
use Nuvion\Resource\Webhooks;
use Nuvion\Transport\StreamTransport;
use Nuvion\Transport\Transport;

final class Client
{
    public const VERSION = '0.1.0';

    /** Both environments issue keys that start with `nv_live_`, so the key cannot say which one it is for. */
    public const HOSTS = [
        'sandbox' => 'https://api.nuvion.dev',
        'production' => 'https://api.nuvion.co',
    ];

    public readonly FundingSessions $fundingSessions;
    public readonly AccountDetails $accountDetails;
    public readonly Accounts $accounts;
    public readonly Transfers $transfers;
    public readonly Webhooks $webhooks;

    /**
     * Keys are held outside the object, so var_dump, var_export, print_r and (array) casts of a client never show one.
     *
     * @var \WeakMap<Client, string>|null
     */
    private static ?\WeakMap $keys = null;
    private readonly string $baseUrl;
    private readonly ?string $apiVersion;
    private readonly float $timeout;
    private readonly int $maxReadRetries;
    private readonly float $retryDelay;
    private readonly Transport $transport;

    /**
     * @param array{
     *   api_key: string,
     *   environment: 'sandbox'|'production',
     *   api_version?: string,
     *   timeout?: float,
     *   max_read_retries?: int,
     *   retry_delay?: float,
     *   transport?: Transport,
     * } $options
     */
    public function __construct(#[\SensitiveParameter] array $options)
    {
        $key = $options['api_key'] ?? null;
        if (!is_string($key) || $key === '') {
            throw new \InvalidArgumentException('api_key is required: a Nuvion secret key.');
        }
        if (str_contains($key, '_pk_')) {
            // Nuvion answers 401 to a publishable key; say why before sending it.
            throw new \InvalidArgumentException('This is a publishable key. The Nuvion API needs a secret key.');
        }
        if (!preg_match('/^[!-~]+$/', $key)) {
            // Spaces or line breaks would break the header, or add one of their own.
            throw new \InvalidArgumentException('api_key has spaces or line breaks in it. Copy the key again.');
        }
        $env = $options['environment'] ?? null;
        if (!is_string($env) || !isset(self::HOSTS[$env])) {
            throw new \InvalidArgumentException('environment is required: "sandbox" or "production".');
        }

        self::$keys ??= new \WeakMap();
        self::$keys[$this] = $key;
        $this->baseUrl = self::HOSTS[$env];
        $version = $options['api_version'] ?? null;
        if ($version !== null && (!is_string($version) || !preg_match('/^[!-~]+$/', $version))) {
            throw new \InvalidArgumentException('api_version must be a date such as 2026-02-06.');
        }
        $this->apiVersion = $version;
        $this->timeout = (float) ($options['timeout'] ?? 30);
        $this->maxReadRetries = max(0, (int) ($options['max_read_retries'] ?? 2));
        $this->retryDelay = max(0.0, (float) ($options['retry_delay'] ?? 0.5));
        $this->transport = $options['transport'] ?? new StreamTransport();

        $this->fundingSessions = new FundingSessions($this);
        $this->accountDetails = new AccountDetails($this);
        $this->accounts = new Accounts($this);
        $this->transfers = new Transfers($this);
        $this->webhooks = new Webhooks($this);
    }

    /** Keeps the key out of var_dump and print_r output. */
    public function __debugInfo(): array
    {
        return ['environment' => array_search($this->baseUrl, self::HOSTS, true), 'api_key' => '[hidden]'];
    }

    /** A copy made by unserialize() would have no key, so a client cannot be serialized: build a new one. */
    public function __serialize(): array
    {
        throw new \LogicException('A Nuvion client cannot be serialized. Create a new one where you need it.');
    }

    /**
     * Sends a request and returns the response's `data`. Reads are retried on 408, 429, 5xx and network failures;
     * writes are sent once, because a retried write can move money twice.
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null): array
    {
        $method = strtoupper($method);
        if ($body !== null) {
            self::assertIntegerAmounts($body);
        }

        $url = $this->baseUrl . $path;
        $query = array_filter($query, static fn ($v) => $v !== null);
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $headers = [
            'Authorization' => 'Bearer ' . (self::$keys[$this] ?? throw new \LogicException('This client has no API key.')),
            'Accept' => 'application/json',
            'User-Agent' => 'nuvion-php/' . self::VERSION,
        ];
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        if ($this->apiVersion !== null) {
            $headers['X-API-Version'] = $this->apiVersion;
        }
        // An empty body is sent as `{}`: json_encode([]) would send a JSON array.
        $payload = match (true) {
            $body === null => null,
            $body === [] => '{}',
            default => json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        };

        $attempts = $method === 'GET' ? $this->maxReadRetries + 1 : 1;
        for ($attempt = 1; ; $attempt++) {
            try {
                $response = $this->transport->send($method, $url, $headers, $payload, $this->timeout);
            } catch (ConnectionException $e) {
                if ($attempt >= $attempts) {
                    throw $e;
                }
                $this->pause($attempt, null);
                continue;
            }

            $retryable = $response->status === 408 || $response->status === 429 || $response->status >= 500;
            if ($retryable && $attempt < $attempts) {
                $this->pause($attempt, $response->header('retry-after'));
                continue;
            }

            $json = json_decode($response->body, true);
            $requestId = $response->header('x-request-id');
            if ($response->status >= 200 && $response->status < 300) {
                if (!is_array($json)) {
                    throw new ApiException($response->status, null, 'Nuvion sent a response that is not JSON.', [], $requestId);
                }
                $data = $json['data'] ?? [];
                return is_array($data) ? $data : ['value' => $data];
            }

            throw self::error($response->status, is_array($json) ? $json : [], $requestId);
        }
    }

    /** @param array<string, mixed> $json */
    private static function error(int $status, array $json, ?string $requestId): ApiException
    {
        $type = isset($json['type']) && is_string($json['type']) ? $json['type'] : null;
        $message = isset($json['message']) && is_string($json['message']) ? $json['message'] : 'Nuvion returned HTTP ' . $status . '.';
        $validations = isset($json['validations']) && is_array($json['validations']) ? $json['validations'] : [];

        // Name the fields Nuvion objected to: that is what makes a refusal fixable.
        $fields = [];
        foreach ($validations as $entry) {
            foreach (is_array($entry) ? $entry : [] as $field => $detail) {
                $why = is_array($detail) ? ($detail['message'] ?? $detail['type'] ?? null) : null;
                $fields[] = $field . ': ' . (is_string($why) ? $why : 'invalid');
            }
        }
        if ($fields !== []) {
            $message .= ' (' . implode('; ', $fields) . ')';
        }

        $class = match (true) {
            $status === 401 => AuthenticationException::class,
            $status === 403 => PermissionException::class,
            $status === 404 => NotFoundException::class,
            $status === 409 => DuplicateException::class,
            $status === 400, $status === 422 => InvalidRequestException::class,
            $status === 429 => RateLimitException::class,
            $status >= 500 => ServerException::class,
            default => ApiException::class,
        };
        return new $class($status, $type, $message, $validations, $requestId);
    }

    /**
     * Amounts are integers in the smallest currency unit. A float would be rounded somewhere along the way,
     * so it is refused before anything is sent.
     *
     * @param array<string, mixed> $body
     */
    private static function assertIntegerAmounts(array $body): void
    {
        foreach ($body as $key => $value) {
            if (is_string($key) && str_contains($key, 'amount') && $value !== null && !is_int($value)) {
                throw new \InvalidArgumentException(
                    "$key must be an integer in the smallest currency unit (10000 is 100.00), not " . get_debug_type($value) . '.'
                );
            }
        }
    }

    /** @internal Waits before `transfers->send()` sends again. */
    public function backoff(int $attempt): void
    {
        $this->pause($attempt, null);
    }

    private function pause(int $attempt, ?string $retryAfter): void
    {
        $seconds = $retryAfter !== null && is_numeric($retryAfter)
            ? min((float) $retryAfter, 30.0)
            // Random jitter spreads out clients that failed at the same moment.
            : $this->retryDelay * (2 ** ($attempt - 1)) * (0.5 + mt_rand() / mt_getrandmax() / 2);
        if ($seconds > 0) {
            usleep((int) ($seconds * 1_000_000));
        }
    }
}
