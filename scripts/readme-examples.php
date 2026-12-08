<?php

/**
 * Runs every ```php example in README.md against the Nuvion sandbox.
 *
 *     NUVION_API_KEY=<sandbox secret key> php scripts/readme-examples.php
 *
 * Each example becomes .readme-check/example-N.php: a few lines that define the ids it names ($accountId, $orderId,
 * ...) with real sandbox values, then the example as written. The funding session example opens a session for
 * 25.00 GBP; the transfer example sends 1.00 GBP by book transfer between the entity's own accounts. The webhook
 * example is served by PHP's built-in server and sent a real delivery body, signed again with a throwaway secret
 * because the original webhook is gone; a changed body must get a 400.
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Nuvion\Client;

$key = getenv('NUVION_API_KEY');
if (!is_string($key) || $key === '') {
    fwrite(STDERR, "Set NUVION_API_KEY to a sandbox secret key.\n");
    exit(2);
}
$root = dirname(__DIR__);
$out = "$root/.readme-check";
preg_match_all('/```php\n(.*?)```/s', (string) file_get_contents("$root/README.md"), $m);
$examples = $m[1];

// Real ids for the names the examples use.
$nuvion = new Client(['api_key' => $key, 'environment' => 'sandbox']);
$gbps = array_values(array_filter(
    iterator_to_array($nuvion->accounts->all(['limit' => 100]), false),
    fn ($a) => $a['currency'] === 'GBP' && ($a['status'] ?? '') === 'active' && !empty($a['nuvion_ban']),
));
usort($gbps, fn ($a, $b) => $b['balance']['available'] <=> $a['balance']['available']);
$party = $nuvion->counterparties->create([
    'type' => 'business', 'nickname' => 'nuvion-php readme',
    'profile' => ['legal_name' => 'nuvion-php readme', 'relationship' => 'supplier', 'email' => 'readme@example.com',
        'registered_address' => ['line1' => '1 Canada Square', 'city' => 'London', 'state_or_province' => 'London', 'postal_code' => 'E14 5AB', 'country' => 'GB']],
]);
$book = $nuvion->paymentDetails->create([
    'payment_method' => 'book-transfer', 'currency' => 'GBP', 'account_holder_name' => 'nuvion-php readme',
    'counterparty_id' => $party['id'], 'account_number' => $gbps[1]['nuvion_ban'],
]);
$fixtures = json_decode((string) file_get_contents("$root/tests/fixtures/webhooks.json"), true);
$delivery = array_values(array_filter($fixtures['deliveries'], fn ($d) => $d['event'] === 'outflows.completed'))[0];

$preamble = '$accountId = ' . var_export($gbps[0]['id'], true) . ";\n"
    . '$counterpartyId = ' . var_export($party['id'], true) . ";\n"
    . '$paymentDetailId = ' . var_export($book['id'], true) . ";\n"
    . '$orderId = ' . var_export(bin2hex(random_bytes(4)), true) . ";\n"
    . '$payoutId = ' . var_export(bin2hex(random_bytes(4)), true) . ";\n";
$client = "\$nuvion = new Nuvion\\Client(['api_key' => getenv('NUVION_API_KEY'), 'environment' => 'sandbox']);\n";

@mkdir($out);
array_map('unlink', glob("$out/*") ?: []);
$failed = 0;
foreach ($examples as $i => $code) {
    $n = $i + 1;
    $path = "$out/example-$n.php";
    // `use` lines stay first; the ids follow them, then the rest of the example as written.
    preg_match('/\A((?:use [^\n]+;\n)*)(.*)\z/s', $code, $parts);
    $setup = $preamble . (str_contains($code, 'new Client(') ? '' : $client);
    $webhook = str_contains($code, 'Webhook::constructEvent');
    $tail = match (true) {
        $webhook => "echo json_encode(['record' => \$record['id'] ?? null]);\n",
        str_contains($code, 'transfers->send(') => "echo 'transfer ', \$transfer['id'], ' ', \$status, \"\\n\";\n",
        default => "echo 'session ', \$session['id'], ' ', \$status, \"\\n\";\n",
    };
    file_put_contents($path, "<?php\n\nrequire " . var_export("$root/vendor/autoload.php", true) . ";\n" . $parts[1] . "\n" . $setup . "\n" . $parts[2] . "\n" . $tail);
    echo "\n--- example-$n.php\n";
    passthru(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' > ' . (PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'), $lint);
    if ($lint !== 0) {
        $failed++;
        echo "FAIL example-$n.php does not parse\n";
        continue;
    }
    if (!$webhook) {
        passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($path), $code);
        if ($code !== 0) {
            $failed++;
            echo "FAIL example-$n.php\n";
        }
        continue;
    }

    // The webhook example is a request handler: serve it and post a real delivery to it.
    $secret = 'nv_wsk_' . bin2hex(random_bytes(32));
    $port = random_int(20000, 40000);
    $env = getenv() + ['NUVION_WEBHOOK_SECRET' => $secret];
    $env['NUVION_WEBHOOK_SECRET'] = $secret;
    $server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", $path], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $out, $env);
    usleep(700_000);
    $post = function (string $body) use ($port, $secret): array {
        $ts = gmdate('Y-m-d\TH:i:s') . '.000Z';
        $sig = hash_hmac('sha256', "$ts." . $body, $secret);
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true, 'content' => $body,
            'header' => "Content-Type: application/json\r\nX-Nuvion-Event-Timestamp: $ts\r\nX-Nuvion-Event-Signature: $sig\r\n"]]);
        $answer = (string) @file_get_contents("http://127.0.0.1:$port/", false, $ctx);
        preg_match('/ (\d{3}) /', $http_response_header[0] ?? '', $s);
        return [(int) ($s[1] ?? 0), $answer];
    };
    [$okStatus, $okBody] = $post($delivery['body']);
    // Signed for the original body, then changed: the handler must refuse it.
    $ts = gmdate('Y-m-d\TH:i:s') . '.000Z';
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true, 'content' => str_replace('"amount":100', '"amount":900', $delivery['body']),
        'header' => "X-Nuvion-Event-Timestamp: $ts\r\nX-Nuvion-Event-Signature: " . hash_hmac('sha256', "$ts." . $delivery['body'], $secret) . "\r\n"]]);
    @file_get_contents("http://127.0.0.1:$port/", false, $ctx);
    preg_match('/ (\d{3}) /', $http_response_header[0] ?? '', $s);
    $changedStatus = (int) ($s[1] ?? 0);
    proc_terminate($server);
    $record = json_decode($okBody, true)['record'] ?? null;
    $ok = $okStatus === 200 && $record === json_decode($delivery['body'], true)['data']['id'] && $changedStatus === 400;
    echo "handler: genuine $okStatus (record " . ($record ?? 'none') . "), changed $changedStatus\n";
    if (!$ok) {
        $failed++;
        echo "FAIL example-$n.php: $okBody\n";
    }
}
echo "\n" . (count($examples) - $failed) . ' of ' . count($examples) . " examples ran\n";
exit($failed === 0 ? 0 : 1);
