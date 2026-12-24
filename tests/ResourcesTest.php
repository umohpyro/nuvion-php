<?php

declare(strict_types=1);

namespace Nuvion\Tests;

use Nuvion\Client;
use Nuvion\Exception\NuvionException;
use PHPUnit\Framework\TestCase;

/** Each method sends the right verb, path, query and body. */
final class ResourcesTest extends TestCase
{
    private FakeTransport $t;

    private function client(int $answers = 1): Client
    {
        $this->t = new FakeTransport(array_fill(0, $answers, FakeTransport::json(200, ['data' => ['id' => 'x']])));
        return new Client(['api_key' => 'nv_live_sk_test', 'environment' => 'sandbox', 'transport' => $this->t, 'retry_delay' => 0]);
    }

    /** @return iterable<string, array{\Closure(Client): mixed, string, string, ?array<string, mixed>}> */
    public static function calls(): iterable
    {
        $e = ['entity_id' => 'ent 1'];
        $q = '?entity_id=ent%201';
        yield 'accounts create' => [fn (Client $c) => $c->accounts->create(['type' => 'virtual', 'currency' => 'GBP'] + $e), 'POST', '/accounts', ['type' => 'virtual', 'currency' => 'GBP'] + $e];
        yield 'accounts update' => [fn (Client $c) => $c->accounts->update('acc_1', ['display_name' => 'Ops']), 'PATCH', '/accounts/acc_1', ['display_name' => 'Ops']];
        yield 'accounts statements' => [fn (Client $c) => $c->accounts->statements('acc_1', $e), 'GET', '/accounts/acc_1/statements' . $q, null];
        yield 'counterparties create' => [fn (Client $c) => $c->counterparties->create(['type' => 'business'] + $e), 'POST', '/counterparties', ['type' => 'business'] + $e];
        yield 'counterparties get' => [fn (Client $c) => $c->counterparties->get('cp/1', $e), 'GET', '/counterparties/cp%2F1' . $q, null];
        yield 'counterparties list' => [fn (Client $c) => $c->counterparties->list(['limit' => 5]), 'GET', '/counterparties?limit=5', null];
        yield 'counterparties update' => [fn (Client $c) => $c->counterparties->update('cp_1', ['nickname' => 'n']), 'PATCH', '/counterparties/cp_1', ['nickname' => 'n']];
        yield 'payment details create' => [fn (Client $c) => $c->paymentDetails->create(['payment_method' => 'book-transfer']), 'POST', '/payment-details', ['payment_method' => 'book-transfer']];
        yield 'payment details get' => [fn (Client $c) => $c->paymentDetails->get('pd_1', $e), 'GET', '/payment-details/pd_1' . $q, null];
        yield 'payment details update' => [fn (Client $c) => $c->paymentDetails->update('pd_1', ['account_holder_name' => 'A']), 'PATCH', '/payment-details/pd_1', ['account_holder_name' => 'A']];
        yield 'fx quotes create' => [fn (Client $c) => $c->fxQuotes->create(['from_currency' => 'GBP', 'to_currency' => 'EUR', 'amount_from' => 100]), 'POST', '/fx-quotes', ['from_currency' => 'GBP', 'to_currency' => 'EUR', 'amount_from' => 100]];
        yield 'fx quotes get' => [fn (Client $c) => $c->fxQuotes->get('q_1'), 'GET', '/fx-quotes/q_1', null];
        yield 'entities get' => [fn (Client $c) => $c->entities->get('ent_1'), 'GET', '/entities/ent_1', null];
        yield 'entities list' => [fn (Client $c) => $c->entities->list(['type' => 'business']), 'GET', '/entities?type=business', null];
        yield 'entities create individual' => [fn (Client $c) => $c->entities->createIndividual(['first_name' => 'A']), 'POST', '/individual-entities', ['first_name' => 'A']];
        yield 'entities update individual' => [fn (Client $c) => $c->entities->updateIndividual('ent_1', ['first_name' => 'B']), 'PATCH', '/individual-entities/ent_1', ['first_name' => 'B']];
        yield 'entities create business' => [fn (Client $c) => $c->entities->createBusiness(['legal_name' => 'A']), 'POST', '/business-entities', ['legal_name' => 'A']];
        yield 'entities update business' => [fn (Client $c) => $c->entities->updateBusiness('ent_1', ['legal_name' => 'B']), 'PATCH', '/business-entities/ent_1', ['legal_name' => 'B']];
        yield 'cards disposable' => [fn (Client $c) => $c->cards->createDisposable(['account_id' => 'a1']), 'POST', '/disposable-cards', ['account_id' => 'a1']];
        yield 'cards virtual' => [fn (Client $c) => $c->cards->createVirtual(['account_id' => 'a1']), 'POST', '/virtual-cards', ['account_id' => 'a1']];
        yield 'cards fee' => [fn (Client $c) => $c->cards->creationFee('a1', ['currency' => 'USD']), 'GET', '/card-creation-fee/a1?currency=USD', null];
        yield 'cards list' => [fn (Client $c) => $c->cards->list(['account_id' => 'a1']), 'GET', '/cards?account_id=a1', null];
        yield 'cards get' => [fn (Client $c) => $c->cards->get('c1', $e), 'GET', '/card-details/c1' . $q, null];
        yield 'cards transactions' => [fn (Client $c) => $c->cards->transactions('c1'), 'GET', '/card-transactions/c1', null];
        yield 'cards freeze' => [fn (Client $c) => $c->cards->freeze('c1'), 'PATCH', '/card-details/c1/freeze', null];
        yield 'cards unfreeze' => [fn (Client $c) => $c->cards->unfreeze('c1', $e), 'PATCH', '/card-details/c1/unfreeze', $e];
        yield 'cards reassign' => [fn (Client $c) => $c->cards->reassign('c1', ['account_id' => 'a2']), 'PATCH', '/cards/c1/account', ['account_id' => 'a2']];
        yield 'cards delete' => [fn (Client $c) => $c->cards->delete('c1', $e), 'DELETE', '/card-details/c1', $e];
        yield 'funding account create' => [fn (Client $c) => $c->cardFundingAccount->create(['name' => 'J']), 'POST', '/card-funding-account', ['name' => 'J']];
        yield 'funding account update' => [fn (Client $c) => $c->cardFundingAccount->update('a1', ['name' => 'K']), 'PATCH', '/card-funding-account/a1', ['name' => 'K']];
        yield 'accounts delete' => [fn (Client $c) => $c->accounts->delete('a1'), 'DELETE', '/accounts/a1', null];
        yield 'accounts delete child' => [fn (Client $c) => $c->accounts->delete('a1', $e), 'DELETE', '/accounts/a1', $e];
        yield 'counterparty deactivate' => [fn (Client $c) => $c->counterparties->deactivate('p1'), 'POST', '/counterparties/p1/deactivate', null];
        yield 'counterparty payment details' => [fn (Client $c) => $c->counterparties->paymentDetails('p1', ['currency' => 'GBP']), 'GET', '/counterparties/p1/payment-details?currency=GBP', null];
        yield 'onboarding progress' => [fn (Client $c) => $c->entities->onboardingProgress('e1'), 'GET', '/onboarding-progress?entity_id=e1', null];
        yield 'submit for review' => [fn (Client $c) => $c->entities->submitForReview('e1'), 'POST', '/onboarding-submissions', ['entity_id' => 'e1']];
        yield 'business categories' => [fn (Client $c) => $c->businessCategories->list(['search' => 'farm']), 'GET', '/business-categories?search=farm', null];
        yield 'webhook test' => [fn (Client $c) => $c->webhooks->test(['entity_webhook_id' => 'w1']), 'POST', '/webhook-tests', ['entity_webhook_id' => 'w1']];
        yield 'bank codes' => [fn (Client $c) => $c->bankCodes->get('NG'), 'GET', '/bank-codes/NG', null];
        yield 'rfis list' => [fn (Client $c) => $c->rfis->list(['status' => 'open']), 'GET', '/rfis?status=open', null];
        yield 'rfis get' => [fn (Client $c) => $c->rfis->get('rfi_1'), 'GET', '/rfis/rfi_1', null];
        yield 'rfis respond' => [fn (Client $c) => $c->rfis->respond('rfi_1', ['information' => 'x']), 'PATCH', '/rfis/rfi_1', ['information' => 'x']];
        yield 'documents upload' => [fn (Client $c) => $c->documents->upload(['key' => 'identity']), 'POST', '/documents', ['key' => 'identity']];
        yield 'webhook logs' => [fn (Client $c) => $c->webhooks->logs(['event_id' => 'ev_1']), 'GET', '/webhook-logs?event_id=ev_1', null];
    }

    /**
     * @dataProvider calls
     * @param \Closure(Client): mixed $call
     * @param array<string, mixed>|null $body
     */
    public function testEachCallSendsTheRightRequest(\Closure $call, string $method, string $path, ?array $body): void
    {
        $call($this->client());
        $req = $this->t->sent[0];
        $this->assertSame($method, $req['method']);
        $this->assertSame('https://api.nuvion.dev' . $path, $req['url']);
        $this->assertSame($body, $req['body'] === null ? null : json_decode($req['body'], true));
    }

    public function testAllWalksCounterpartiesEntitiesAndWebhookLogs(): void
    {
        foreach (['counterparties' => fn (Client $c) => $c->counterparties->all(), 'entities' => fn (Client $c) => $c->entities->all(), 'webhook-logs' => fn (Client $c) => $c->webhooks->allLogs()] as $path => $all) {
            $this->t = new FakeTransport([
                FakeTransport::json(200, ['data' => ['data' => [['id' => 'a']], 'meta' => ['pagination' => ['has_next' => true, 'next_cursor' => 'c2']]]]),
                FakeTransport::json(200, ['data' => ['data' => [['id' => 'b']], 'meta' => ['pagination' => ['has_next' => false]]]]),
            ]);
            $c = new Client(['api_key' => 'nv_live_sk_test', 'environment' => 'sandbox', 'transport' => $this->t]);
            $this->assertSame(['a', 'b'], array_column(iterator_to_array($all($c), false), 'id'));
            $this->assertSame("https://api.nuvion.dev/$path?cursor=c2", $this->t->sent[1]['url']);
        }
    }

    public function testRetrieveEventRecordReadsTheRecordTheEventIsAbout(): void
    {
        $c = $this->client(5);
        $this->assertSame(['id' => 'x'], $c->retrieveEventRecord(['event' => 'outflows.completed', 'data' => ['id' => 'tr_1', 'entity_id' => 'ent_2', 'account' => ['id' => 'acc_9']]]));
        $c->retrieveEventRecord(['event' => 'accounts.created', 'data' => ['account' => ['id' => 'acc_1']]]);
        $c->retrieveEventRecord(['event' => 'account_details.created', 'data' => ['account_details' => ['id' => 'ad_1']]]);
        $c->retrieveEventRecord(['event' => 'funding_sessions.updated', 'data' => ['id' => 'x', 'funding_session_id' => 'fs_1']]);
        $c->retrieveEventRecord(['event' => 'entities.updated', 'data' => ['id' => 'ent_1', 'entity_id' => 'ent_1']]);
        $this->assertSame([
            'https://api.nuvion.dev/transfers/tr_1?entity_id=ent_2',
            'https://api.nuvion.dev/accounts/acc_1',
            'https://api.nuvion.dev/account-details/ad_1',
            'https://api.nuvion.dev/funding-sessions/fs_1',
            'https://api.nuvion.dev/entities/ent_1',
        ], array_column($this->t->sent, 'url'));
    }

    public function testRetrieveEventRecordRefusesATestEventAndAnUnknownOne(): void
    {
        $c = $this->client();
        foreach ([[['event' => 'inflows.completed', 'data' => ['webhook_id' => 'w']], 'test event'], [['event' => 'cards.created', 'data' => ['id' => 'c']], 'cannot fetch']] as [$event, $why]) {
            try {
                $c->retrieveEventRecord($event);
                $this->fail('expected NuvionException');
            } catch (NuvionException $e) {
                $this->assertStringContainsString($why, $e->getMessage());
            }
        }
        $this->assertSame([], $this->t->sent);
    }

    public function testAllWalksTheCardLists(): void
    {
        foreach (['cards' => fn (Client $c) => $c->cards->all(), 'payments' => fn (Client $c) => $c->cards->allTransactions('c1')] as $key => $all) {
            $this->t = new FakeTransport([
                FakeTransport::json(200, ['data' => [$key => [['id' => 'a']], 'pagination' => ['has_next' => true, 'next_cursor' => 'n2']]]),
                FakeTransport::json(200, ['data' => [$key => [['id' => 'b']], 'pagination' => ['has_next' => false]]]),
            ]);
            $c = new Client(['api_key' => 'nv_live_sk_test', 'environment' => 'sandbox', 'transport' => $this->t]);
            $this->assertSame(['a', 'b'], array_column(iterator_to_array($all($c), false), 'id'), $key);
            $this->assertStringEndsWith('cursor=n2', $this->t->sent[1]['url']);
            if ($key === 'cards') {
                $this->assertStringContainsString('limit=100', $this->t->sent[0]['url']);
            }
        }
    }
}
