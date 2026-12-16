<?php

namespace App\Tests\Conscribo;

use App\Conscribo\ConscriboClient;
use App\Conscribo\ConscriboException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

class ConscriboClientTest extends TestCase
{
    /** @var list<array{method: string, url: string, body: array, headers: array}> */
    private array $requests = [];

    /**
     * @param list<MockResponse> $responses answered in order, after the login
     */
    private function client(array $responses, string $account = 'durf'): ConscriboClient
    {
        $responses = [new JsonMockResponse(['sessionId' => 'abc', 'status' => 200]), ...$responses];
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses) {
            $this->requests[] = [
                'method' => $method,
                'url' => $url,
                'body' => json_decode($options['body'] ?? 'null', true) ?? [],
                'headers' => $options['normalized_headers'],
            ];

            return array_shift($responses) ?? self::fail('Unexpected request ' . $url);
        });

        return new ConscriboClient($http, $account, 'portal-api', 'secret');
    }

    private static function relations(array $relations, ?int $total = null): JsonMockResponse
    {
        $keyed = [];
        foreach ($relations as $i => $relation) {
            $keyed[(string) ($i + 1)] = $relation;
        }

        return new JsonMockResponse(['resultCount' => (string) ($total ?? count($relations)), 'relations' => $keyed, 'status' => 200]);
    }

    public function testIsOffWithoutAccount(): void
    {
        self::assertFalse(new ConscriboClient(new MockHttpClient(), '', 'u', 'p')->isEnabled());
        self::assertTrue(new ConscriboClient(new MockHttpClient(), 'durf', 'u', 'p')->isEnabled());
    }

    public function testLogsInAndSendsTheSessionAndVersion(): void
    {
        $client = $this->client([self::relations([])]);

        $client->findByEmail('a@example.com', ['code']);

        self::assertSame('https://api.secure.conscribo.nl/durf/sessions/', $this->requests[0]['url']);
        self::assertSame(['userName' => 'portal-api', 'passPhrase' => 'secret'], $this->requests[0]['body']);
        self::assertSame('https://api.secure.conscribo.nl/durf/relations/filters/', $this->requests[1]['url']);
        self::assertSame(['X-Conscribo-SessionId: abc'], $this->requests[1]['headers']['x-conscribo-sessionid']);
        self::assertSame(['X-Conscribo-API-Version: ' . ConscriboClient::API_VERSION], $this->requests[1]['headers']['x-conscribo-api-version']);
    }

    public function testFindsOnlyTheExactAddressIgnoringCase(): void
    {
        // Conscribo's "~" search also returns addresses that merely contain the one asked for
        $client = $this->client([self::relations([
            ['code' => '1', 'email' => 'Lotte.Lid@Example.com'],
            ['code' => '2', 'email' => 'charlotte.lid@example.com'],
            ['code' => '3', 'email' => 'lotte.lid@example.com.au'],
        ])]);

        $found = $client->findByEmail(' lotte.lid@example.com ', ['code']);

        self::assertSame(['1'], array_column($found, 'code'));
        self::assertSame([['fieldName' => 'email', 'operator' => '~', 'value' => 'lotte.lid@example.com']], $this->requests[1]['body']['filters']);
    }

    public function testNeverSearchesForAnEmptyAddress(): void
    {
        // An empty filter value matches every relation in the administration
        $client = $this->client([]);

        self::assertSame([], $client->findByEmail('  ', ['code']));
        self::assertSame([], $this->requests);
    }

    public function testReadsEveryPage(): void
    {
        $page = fn(int $from, int $count) => array_map(fn(int $i) => ['code' => (string) $i, 'email' => "m$i@example.com"], range($from, $from + $count - 1));
        $client = $this->client([self::relations($page(1, 1000), 1500), self::relations($page(1001, 500), 1500)]);

        $all = $client->all(['code']);

        self::assertCount(1500, $all);
        self::assertSame([0, 1000], array_map(fn(array $r) => $r['body']['offset'], array_slice($this->requests, 1)));
    }

    public function testReportsAnErrorFromTheBody(): void
    {
        $client = $this->client([new JsonMockResponse([
            'status' => 400,
            'responseMessages' => ['error' => [['message' => 'Onvoldoende rechten op het relatiebeheer.', 'code' => 'AUTH/FORBIDDEN']]],
        ], ['http_code' => 400])]);

        $this->expectException(ConscriboException::class);
        $this->expectExceptionMessage('AUTH/FORBIDDEN');
        $client->findByEmail('a@example.com', ['code']);
    }

    public function testReportsAFailedLogin(): void
    {
        $http = new MockHttpClient(new JsonMockResponse([
            'status' => 400,
            'responseMessages' => ['error' => [['message' => 'Invalid', 'code' => 'AUTH/INVALID_USER_PASS']]],
        ]));

        $this->expectException(ConscriboException::class);
        $this->expectExceptionMessage('AUTH/INVALID_USER_PASS');
        new ConscriboClient($http, 'durf', 'u', 'p')->findByEmail('a@example.com', ['code']);
    }

    public function testReportsAnUnreachableServer(): void
    {
        $http = new MockHttpClient(new MockResponse('', ['error' => 'Could not resolve host']));

        $this->expectException(ConscriboException::class);
        new ConscriboClient($http, 'durf', 'u', 'p')->findByEmail('a@example.com', ['code']);
    }

    public function testFindsOnePersonByRelationNumber(): void
    {
        $client = $this->client([self::relations([['code' => '42', 'email' => 'a@example.com']])]);

        self::assertSame('42', $client->findByCode(' 42 ', ['code'])['code']);
        self::assertSame([['fieldName' => 'code', 'operator' => '=', 'value' => '42']], $this->requests[1]['body']['filters']);
    }

    public function testNeverSearchesForAnEmptyRelationNumber(): void
    {
        self::assertNull($this->client([])->findByCode('', ['code']));
        self::assertSame([], $this->requests);
    }

    private static function groupList(): JsonMockResponse
    {
        return new JsonMockResponse(['status' => 200, 'entityGroups' => [
            ['id' => '15', 'name' => 'Ex-leden', 'type' => 'archive', 'members' => [['entityId' => '3', 'entityType' => 'persoon']]],
            ['id' => '6', 'name' => 'Leden', 'type' => 'universal', 'members' => [
                ['entityId' => '1', 'entityType' => 'persoon'],
                ['entityId' => '2', 'entityType' => 'leverancier'],
                ['entityId' => 4, 'entityType' => 'persoon'],
            ]],
        ]]);
    }

    public function testReadsThePeopleInAGroup(): void
    {
        self::assertSame(['1', '4'], $this->client([self::groupList()])->groupMembers('leden'));
        self::assertSame('GET', $this->requests[1]['method']);
        self::assertSame('https://api.secure.conscribo.nl/durf/relations/groups/', $this->requests[1]['url']);
    }

    public function testReportsAMissingGroup(): void
    {
        $client = $this->client([self::groupList()]);

        $this->expectException(ConscriboException::class);
        $this->expectExceptionMessage('no group "Members"');
        $client->groupMembers('Members');
    }

    public function testRefusesMaskedRelationNumbers(): void
    {
        // Without rights on the field, everyone has this same "number"
        $client = $this->client([self::relations([['code' => 'Vertrouwelijk', 'email' => 'a@example.com']])]);

        $this->expectException(ConscriboException::class);
        $this->expectExceptionMessage('may not see the relation numbers');
        $client->all([]);
    }

    public function testRefusesMaskedRelationNumbersInAGroup(): void
    {
        $client = $this->client([new JsonMockResponse(['status' => 200, 'entityGroups' => [
            ['name' => 'Leden', 'members' => [['entityId' => 'Vertrouwelijk', 'entityType' => 'persoon']]],
        ]])]);

        $this->expectException(ConscriboException::class);
        $client->groupMembers('Leden');
    }
}
