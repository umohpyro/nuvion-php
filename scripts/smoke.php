<?php

/**
 * Runs every call of this release against the Nuvion sandbox.
 *
 *     NUVION_API_KEY=<sandbox secret key> php scripts/smoke.php
 *     php scripts/smoke.php --entities     also creates and updates two child entities (they stay in the sandbox)
 *
 * It sends 1.00 GBP by book transfer three times between the entity's own GBP accounts (one plain, one with the first
 * answer thrown away to show a lost answer is sent again and still pays once, and a reused reference that is refused),
 * opens an open-banking funding session, creates one account, a counterparty and a payment detail, and registers a
 * webhook that it deletes at the end. The key is read from the environment and never printed.
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Nuvion\Client;
use Nuvion\Exception\ApiException;
use Nuvion\Exception\ConnectionException;
use Nuvion\Exception\TransferReferenceConflictException;
use Nuvion\Transport\Response;
use Nuvion\Transport\StreamTransport;
use Nuvion\Transport\Transport;
use Nuvion\Webhook;

$key = getenv('NUVION_API_KEY');
if (!is_string($key) || $key === '') {
    fwrite(STDERR, "Set NUVION_API_KEY to a sandbox secret key.\n");
    exit(2);
}

/** Lets the first POST /transfers reach Nuvion, then throws its answer away, as a dropped connection would. */
final class DropFirstPostAnswer implements Transport
{
    public int $posts = 0;
    public bool $dropped = false;

    public function __construct(private Transport $inner = new StreamTransport())
    {
    }

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        $response = $this->inner->send($method, $url, $headers, $body, $timeout);
        if ($method === 'POST' && str_ends_with($url, '/transfers')) {
            $this->posts++;
            if (!$this->dropped) {
                $this->dropped = true;
                throw new ConnectionException('the answer was thrown away by the smoke script');
            }
        }
        return $response;
    }
}

$passed = 0;
$failed = [];
function step(string $name, callable $fn): mixed
{
    global $passed, $failed;
    try {
        $out = $fn();
        $passed++;
        echo "  ok   $name" . (is_string($out) && $out !== '' ? ": $out" : '') . "\n";
        return $out;
    } catch (Throwable $e) {
        $failed[] = $name;
        echo "  FAIL $name: " . $e::class . ': ' . $e->getMessage() . "\n";
        return null;
    }
}
function expect(bool $ok, string $what): void
{
    if (!$ok) {
        throw new RuntimeException("expected $what");
    }
}
function rejects(callable $fn, int $status): string
{
    try {
        $fn();
    } catch (ApiException $e) {
        expect($e->httpStatus === $status, "HTTP $status, got $e->httpStatus");
        return "$e->httpStatus $e->type";
    }
    throw new RuntimeException("expected HTTP $status");
}
function ref(string $what): string
{
    return "nuvion-php-smoke-$what-" . bin2hex(random_bytes(4));
}
/** @return list<mixed> */
function first(iterable $items, int $n): array
{
    $out = [];
    foreach ($items as $item) {
        $out[] = $item;
        if (count($out) === $n) {
            break;
        }
    }
    return $out;
}

$nuvion = new Client(['api_key' => $key, 'environment' => 'sandbox']);
$GB = ['line1' => '1 Canada Square', 'city' => 'London', 'state_or_province' => 'London', 'postal_code' => 'E14 5AB', 'country' => 'GB'];

// --- Webhook first, so the deliveries of everything below are logged against it.
$webhook = step('webhooks.create', function () use ($nuvion) {
    $w = $nuvion->webhooks->create([
        'url' => 'https://nuvion-php-smoke.invalid/hook', 'description' => 'nuvion-php smoke (deleted at the end)',
        'expires_in' => 2_592_000, 'enabled_events' => ['all' => true],
    ]);
    expect(!empty($w['id']) && str_starts_with((string) ($w['secret'] ?? ''), 'nv_wsk_'), 'an id and an nv_wsk_ secret');
    return $w;
});

// --- Entities and accounts
$accounts = step('accounts.all (every page)', fn () => iterator_to_array($nuvion->accounts->all(['limit' => 50]), false)) ?? [];
echo '       ' . count($accounts) . " accounts\n";
$root = $accounts[0]['entity_id'] ?? '';
step('entities.list', fn () => count($nuvion->entities->list(['limit' => 5])['data']) . ' on the first page');
step('entities.get', function () use ($nuvion, $root) {
    $e = $nuvion->entities->get($root);
    expect($e['entity']['id'] === $root, 'the entity');
    return (string) $e['entity']['status'];
});
step('entities.all (two pages of 1)', fn () => expect(count(first($nuvion->entities->all(['limit' => 1]), 2)) === 2, 'two entities'));

if (in_array('--entities', $argv, true)) {
    $tag = dechex((int) (microtime(true) * 1000));
    $ids = [];
    step('entities.createIndividual', function () use ($nuvion, $tag, &$ids) {
        $r = $nuvion->entities->createIndividual(['name' => "Smoke Person $tag", 'person' => [
            'first_name' => 'Smoke', 'last_name' => "Person $tag", 'date_of_birth' => '1990-01-15', 'email' => "smoke.$tag@example.com",
            'nationality' => 'GB', 'gender' => 'f', 'phonenumber' => '+447700900123',
        ]]);
        $ids['individual'] = $r['entity']['id'] ?? $r['id'] ?? null;
        expect(is_string($ids['individual']), 'an entity id');
        return $ids['individual'];
    });
    step('entities.updateIndividual', function () use ($nuvion, &$ids) {
        $nuvion->entities->updateIndividual($ids['individual'], ['person' => ['middle_name' => 'Updated']]);
        expect(($nuvion->entities->get($ids['individual'])['person']['middle_name'] ?? null) === 'Updated', 'the new middle name');
    });
    step('entities.createBusiness', function () use ($nuvion, $tag, &$ids) {
        $r = $nuvion->entities->createBusiness(['name' => "Smoke Business $tag", 'business' => [
            'legal_name' => "Smoke Business $tag Limited", 'industry' => 'Technology', 'email' => "biz.$tag@example.com", 'type' => 'llc',
            'description' => 'A test business made by the nuvion-php smoke script.', 'registration_number' => "SMOKE-$tag",
            'incorporation_meta' => ['year' => 2020, 'month' => 1, 'country' => 'GB', 'state' => 'London'],
        ]]);
        $ids['business'] = $r['entity']['id'] ?? $r['id'] ?? null;
        expect(is_string($ids['business']), 'an entity id');
        return $ids['business'];
    });
    step('entities.updateBusiness', function () use ($nuvion, $tag, &$ids) {
        $nuvion->entities->updateBusiness($ids['business'], ['business' => ['trade_name' => "Smoke $tag"]]);
        expect(($nuvion->entities->get($ids['business'])['business']['trade_name'] ?? null) === "Smoke $tag", 'the new trade name');
    });
}

// The richest active GBP account pays; another GBP account of the same entity receives the book transfers, so the
// account made below stays empty and can be deleted.
$gbps = array_values(array_filter($accounts, fn ($a) => $a['currency'] === 'GBP' && ($a['status'] ?? '') === 'active' && !empty($a['nuvion_ban'])));
usort($gbps, fn ($a, $b) => $b['balance']['available'] <=> $a['balance']['available']);
[$gbp, $target] = $gbps + [[], []];

step('accounts.list', fn () => expect(count($nuvion->accounts->list(['limit' => 2])['data']) === 2, 'a page of two'));
$created = step('accounts.create', function () use ($nuvion) {
    $a = $nuvion->accounts->create(['type' => 'checking', 'currency' => 'GBP', 'display_name' => 'nuvion-php smoke ' . time()])['account'];
    expect(!empty($a['id']) && !empty($a['nuvion_ban']), 'an account with a nuvion_ban');
    return $a;
});
step('accounts.get', function () use ($nuvion, $gbp) {
    $a = $nuvion->accounts->get($gbp['id'])['account'];
    expect($a['id'] === $gbp['id'] && is_int($a['balance']['available']), 'the account and an integer balance');
    return 'balance ' . $a['balance']['available'];
});
step('accounts.update', function () use ($nuvion, $created) {
    $name = $created['display_name'] . ' renamed';
    $nuvion->accounts->update($created['id'], ['display_name' => $name]);
    expect($nuvion->accounts->get($created['id'])['account']['display_name'] === $name, 'the new name');
});
step('accounts.statements', function () use ($nuvion, $gbp) {
    $s = $nuvion->accounts->statements($gbp['id'], ['year' => (int) gmdate('Y'), 'month' => (int) gmdate('n'), 'limit' => 5]);
    expect($s['account_id'] === $gbp['id'] && is_array($s['transactions']) && isset($s['pagination']), 'a statement');
    return count($s['transactions']) . ' transactions';
});
step('accountDetails.list and get', function () use ($nuvion) {
    $page = $nuvion->accountDetails->list(['limit' => 5])['data'];
    expect($page !== [], 'account details');
    expect($nuvion->accountDetails->get($page[0]['id'])['account_detail']['id'] === $page[0]['id'], 'the same record from get');
});
step('accountDetails.create', function () use ($nuvion, $created) {
    $d = $nuvion->accountDetails->create(['account_id' => $created['id']]);
    $rec = $d['account_details'] ?? $d;
    expect(!empty($rec['id']) && $rec['account_id'] === $created['id'], 'details for the new account');
    return (string) $rec['status'];
});
step('bankCodes.get', function () use ($nuvion) {
    $banks = $nuvion->bankCodes->get('NG');
    expect(array_is_list($banks) && !empty($banks[0]['bank_name']), 'a list of banks');
    return count($banks) . ' banks in NG';
});
$quote = step('fxQuotes.create', function () use ($nuvion, $gbp) {
    $q = $nuvion->fxQuotes->create(['from_currency' => 'GBP', 'to_currency' => 'EUR', 'amount_from' => 1000, 'account_id' => $gbp['id']]);
    expect(!empty($q['id']) && is_int($q['amount_to']), 'a quote');
    return $q;
});
step('fxQuotes.get', fn () => expect($nuvion->fxQuotes->get($quote['id'])['id'] === $quote['id'], 'the quote'));

// --- Counterparties, payment details and transfers
$party = step('counterparties.create', fn () => $nuvion->counterparties->create([
    'type' => 'business', 'nickname' => 'nuvion-php smoke account',
    'profile' => ['legal_name' => 'nuvion-php smoke', 'relationship' => 'supplier', 'email' => 'smoke@example.com', 'registered_address' => $GB],
]));
step('counterparties.update and get', function () use ($nuvion, $party) {
    $nuvion->counterparties->update($party['id'], ['nickname' => 'nuvion-php smoke account (renamed)']);
    expect($nuvion->counterparties->get($party['id'])['nickname'] === 'nuvion-php smoke account (renamed)', 'the new nickname');
});
step('counterparties.list and all', function () use ($nuvion, $party) {
    expect(count($nuvion->counterparties->list(['limit' => 1])['data']) === 1, 'a page of one');
    foreach ($nuvion->counterparties->all(['limit' => 100]) as $c) {
        if ($c['id'] === $party['id']) {
            return;
        }
    }
    throw new RuntimeException('expected the counterparty in all()');
});
$book = step('paymentDetails.create (book)', fn () => $nuvion->paymentDetails->create([
    'payment_method' => 'book-transfer', 'currency' => 'GBP', 'account_holder_name' => 'nuvion-php smoke',
    'counterparty_id' => $party['id'], 'account_number' => $target['nuvion_ban'],
]));
step('paymentDetails.update and get', function () use ($nuvion, $book) {
    $nuvion->paymentDetails->update($book['id'], ['account_holder_name' => 'nuvion-php smoke renamed']);
    expect($nuvion->paymentDetails->get($book['id'])['id'] === $book['id'], 'the payment detail');
});

$params = fn (string $label) => [
    'account_id' => $gbp['id'], 'counterparty_id' => $party['id'], 'payment_detail_id' => $book['id'], 'amount' => 100,
    'currency' => 'GBP', 'payment_type' => 'book-transfer', 'narration' => "nuvion-php smoke $label", 'unique_reference' => ref($label),
];
step('transfers.send (book)', function () use ($nuvion, $params) {
    $t = $nuvion->transfers->send($params('send'));
    expect(!empty($t['id']), 'a transfer');
    return "{$t['id']} {$t['status']}";
});
$lostParams = $params('lost');
$sent = step('transfers.send (book, first answer lost)', function () use ($key, $nuvion, $lostParams) {
    $drop = new DropFirstPostAnswer();
    $t = (new Client(['api_key' => $key, 'environment' => 'sandbox', 'transport' => $drop, 'retry_delay' => 1]))->transfers->send($lostParams);
    expect($drop->dropped && $drop->posts === 2, 'a first answer thrown away, then a resend');
    $matches = $nuvion->transfers->list(['unique_reference' => $lostParams['unique_reference'], 'limit' => 10])['data'];
    expect(count($matches) === 1 && $matches[0]['id'] === $t['id'], 'exactly one transfer for the reference, the one returned');
    return $t;
});
step('transfers.send with that reference for another amount', function () use ($nuvion, $lostParams) {
    try {
        $nuvion->transfers->send(['amount' => 200] + $lostParams);
    } catch (TransferReferenceConflictException $e) {
        expect($e->transfer['amount'] === 100, 'the existing transfer on the error');
        return 'the reference already pays 1.00 GBP';
    }
    throw new RuntimeException('a reused reference was accepted');
});
step('transfers.get, list and all', function () use ($nuvion, $sent) {
    expect($nuvion->transfers->get($sent['id'])['id'] === $sent['id'], 'the transfer');
    expect(count($nuvion->transfers->list(['limit' => 1])['data']) === 1, 'a page of one');
    expect(count(first($nuvion->transfers->all(['limit' => 1]), 2)) === 2, 'two transfers over two pages');
});
step('retrieveEventRecord (outflows.completed)', function () use ($nuvion, $sent, $root) {
    $r = $nuvion->retrieveEventRecord(['event' => 'outflows.completed', 'data' => ['id' => $sent['id'], 'entity_id' => $root]]);
    expect($r['id'] === $sent['id'], 'the transfer');
});

// --- Funding sessions
$session = step('fundingSessions.create (open banking)', function () use ($nuvion, $gbp) {
    $s = $nuvion->fundingSessions->create([
        'account_id' => $gbp['id'], 'amount' => 10000, 'currency' => 'GBP', 'country_code' => 'GB', 'funding_type' => 'open-banking',
        'redirect_url' => 'https://example.com/paid', 'unique_reference' => ref('session'), 'narration' => 'nuvion-php smoke',
    ]);
    expect(!empty($s['id']) && !empty($s['checkout_url']), 'a session with a checkout_url');
    return $s;
});
step('fundingSessions.get', fn () => expect($nuvion->fundingSessions->get($session['id'])['id'] === $session['id'], 'the session'));
step('fundingSessions.list and all', fn () => expect(
    count($nuvion->fundingSessions->list(['limit' => 1])['data']) === 1 && count(first($nuvion->fundingSessions->all(['limit' => 1]), 2)) === 2,
    'two sessions',
));

// --- Errors before and at the API
step('a publishable key is refused before sending', function () {
    try {
        new Client(['api_key' => 'nv_live_pk_x', 'environment' => 'sandbox']);
    } catch (InvalidArgumentException) {
        return;
    }
    throw new RuntimeException('a publishable key was accepted');
});
step('a missing transfer is a 404 with a request id', function () use ($nuvion) {
    try {
        $nuvion->transfers->get('01M0000000000000000000000Z');
    } catch (ApiException $e) {
        expect($e->httpStatus === 404 && $e->requestId !== null, 'a 404 with a request id');
        return (string) $e->type;
    }
    throw new RuntimeException('expected a 404');
});

// --- Webhook management, a test delivery, and its log
step('webhooks.get, list, all, update', function () use ($nuvion, $webhook) {
    expect($nuvion->webhooks->get($webhook['id'])['id'] === $webhook['id'], 'the webhook');
    expect(count($nuvion->webhooks->list(['limit' => 1])['data']) === 1, 'a page');
    $found = false;
    foreach ($nuvion->webhooks->all(['limit' => 50]) as $w) {
        $found = $found || $w['id'] === $webhook['id'];
    }
    expect($found, 'the webhook in all()');
    $nuvion->webhooks->update($webhook['id'], ['description' => 'nuvion-php smoke (updated)']);
    expect($nuvion->webhooks->get($webhook['id'])['description'] === 'nuvion-php smoke (updated)', 'the new description');
});
step('a test delivery', function () use ($nuvion, $webhook) {
    // Not part of the SDK's surface: request() reaches any endpoint.
    $log = $nuvion->request('POST', '/webhook-tests', [], ['entity_webhook_id' => $webhook['id'], 'event_group' => 'inflows', 'event_name' => 'completed']);
    expect(!empty($log['request']['headers']), 'a delivery log');
});
step('webhooks.logs and allLogs; the test delivery verifies', function () use ($nuvion, $webhook) {
    $every = iterator_to_array($nuvion->webhooks->allLogs(['entity_webhook_id' => $webhook['id'], 'limit' => 100]), false);
    expect(count($nuvion->webhooks->logs(['entity_webhook_id' => $webhook['id'], 'limit' => 1])['data']) === 1, 'a page of logs');
    // The log holds the body as parsed JSON. For the test delivery, compact JSON gives the signed string again; for
    // other events it may not, which is why a receiver must verify the raw body.
    foreach ($every as $x) {
        if (($x['request']['body']['data']['webhook_id'] ?? null) === $webhook['id']) {
            $raw = json_encode($x['request']['body'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            Webhook::constructEvent((string) $raw, $x['request']['headers'], $webhook['secret'], null);
            return count($every) . ' deliveries logged';
        }
    }
    throw new RuntimeException('expected the test delivery in the log');
});

// --- Clean up
step('webhooks.delete', function () use ($nuvion, $webhook) {
    $nuvion->webhooks->delete($webhook['id']);
    return rejects(fn () => $nuvion->webhooks->get($webhook['id']), 404);
});
if ($created) {
    try { // not in the SDK's surface; the smoke account would otherwise pile up
        $nuvion->request('DELETE', '/accounts/' . $created['id']);
    } catch (Throwable $e) {
        echo "note: the smoke account was not deleted ({$e->getMessage()})\n";
    }
}

echo "\n$passed passed, " . count($failed) . " failed\n";
exit($failed === [] ? 0 : 1);
