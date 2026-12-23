<?php

namespace App\Conscribo;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads relations (people) from Durf's administration through the Conscribo REST API, as a user
 * that only has read rights on them. Each use logs in afresh: a session is tied to the IP address
 * that started it and expires after half an hour, and this runs a few times a day at most.
 *
 * @see https://www.conscribo.nl/APIDocs
 */
class ConscriboClient
{
    public const string API_VERSION = '1.20260414';
    private const int PAGE_SIZE = 1000;
    /** What Conscribo gives, without an error, for a text field this user may not see */
    private const string MASKED = 'Vertrouwelijk';

    private ?string $sessionId = null;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire(env: 'CONSCRIBO_ACCOUNT')]
        private readonly string              $account = '',
        #[Autowire(env: 'CONSCRIBO_USERNAME')]
        private readonly string              $username = '',
        #[Autowire(env: 'CONSCRIBO_PASSWORD')]
        private readonly string              $password = '',
    ) {}

    public function isEnabled(): bool
    {
        return $this->account !== '' && $this->username !== '' && $this->password !== '';
    }

    /**
     * People whose email address is exactly this one, ignoring case. Conscribo's "~" filter
     * finds the address anywhere in the field, so the matches are narrowed down here.
     *
     * @param list<string> $fields
     * @return list<array<string, mixed>>
     * @throws ConscriboException
     */
    public function findByEmail(string $email, array $fields): array
    {
        $email = trim($email);
        // An empty filter value matches every relation
        if ($email === '') {
            return [];
        }

        $relations = $this->filter([...$fields, 'email'], [['fieldName' => 'email', 'operator' => '~', 'value' => $email]]);

        return array_values(array_filter(
            $relations,
            fn(array $relation) => strcasecmp(trim((string) ($relation['email'] ?? '')), $email) === 0,
        ));
    }

    /**
     * The person with this relation number, if any.
     *
     * @param list<string> $fields
     * @return array<string, mixed>|null
     * @throws ConscriboException
     */
    public function findByCode(string $code, array $fields): ?array
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        foreach ($this->filter([...$fields, 'code', 'email'], [['fieldName' => 'code', 'operator' => '=', 'value' => $code]]) as $relation) {
            if ((string) ($relation['code'] ?? '') === $code) {
                return $relation;
            }
        }

        return null;
    }

    /**
     * Every person, page by page; also those without an email address, who can still be linked
     * to an account by relation number.
     *
     * @param list<string> $fields
     * @return list<array<string, mixed>>
     * @throws ConscriboException
     */
    public function all(array $fields): array
    {
        return $this->filter([...$fields, 'code', 'email'], []);
    }

    /**
     * The relation numbers of the people in the group with this name.
     *
     * @return list<string>
     * @throws ConscriboException also when there is no such group
     */
    public function groupMembers(string $name): array
    {
        $name = trim($name);
        foreach ($this->request('GET', 'relations/groups/')['entityGroups'] ?? [] as $group) {
            if (strcasecmp(trim((string) ($group['name'] ?? '')), $name) !== 0) {
                continue;
            }
            $people = array_filter(
                array_values((array) ($group['members'] ?? [])),
                fn(array $member) => ($member['entityType'] ?? 'persoon') === 'persoon',
            );

            return array_values(array_map(fn(array $member) => self::visibleCode($member['entityId'] ?? ''), $people));
        }

        throw new ConscriboException(sprintf('Conscribo has no group "%s", or this user may not see it.', $name));
    }

    /**
     * @param list<string> $fields
     * @param list<array<string, mixed>> $filters
     * @return list<array<string, mixed>>
     * @throws ConscriboException
     */
    private function filter(array $fields, array $filters): array
    {
        $relations = [];
        $offset = 0;
        do {
            $data = $this->request('POST', 'relations/filters/', [
                'requestedFields' => array_values(array_unique($fields)),
                'filters' => $filters,
                'entityType' => 'persoon',
                'limit' => self::PAGE_SIZE,
                'offset' => $offset,
            ]);
            // Keyed "1", "2", ... rather than a list
            $page = array_values((array) ($data['relations'] ?? []));
            foreach ($page as &$relation) {
                // Masked, everyone would share one number and be taken for one person: no number then
                if (($relation['code'] ?? null) === self::MASKED) {
                    $relation['code'] = null;
                }
            }
            unset($relation);
            array_push($relations, ...$page);
            $offset += self::PAGE_SIZE;
        } while (count($page) === self::PAGE_SIZE && $offset < (int) ($data['resultCount'] ?? 0));

        return $relations;
    }

    /**
     * The relation number, unless it is masked: then everyone has the same one, and all people
     * would be taken for one person.
     *
     * @throws ConscriboException
     */
    private static function visibleCode(mixed $code): string
    {
        $code = (string) $code;
        if ($code === self::MASKED) {
            throw new ConscriboException('This Conscribo user may not see the relation numbers (Relatienummer); give it read rights on that field.');
        }

        return $code;
    }

    /**
     * @return array<string, mixed>
     * @throws ConscriboException
     */
    private function request(string $method, string $path, array $body = []): array
    {
        if (!$this->isEnabled()) {
            throw new ConscriboException('Conscribo is not configured.');
        }
        $this->sessionId ??= $this->logIn();

        return $this->send($method, $path, $body, ['X-Conscribo-SessionId' => $this->sessionId]);
    }

    /**
     * @throws ConscriboException
     */
    private function logIn(): string
    {
        $data = $this->send('POST', 'sessions/', ['userName' => $this->username, 'passPhrase' => $this->password]);
        if (!is_string($data['sessionId'] ?? null) || $data['sessionId'] === '') {
            throw new ConscriboException('Conscribo login returned no session.');
        }

        return $data['sessionId'];
    }

    /**
     * @return array<string, mixed>
     * @throws ConscriboException
     */
    private function send(string $method, string $path, array $body, array $headers = []): array
    {
        try {
            $response = $this->httpClient->request($method, sprintf('https://api.secure.conscribo.nl/%s/%s', rawurlencode($this->account), $path), [
                ...($body === [] ? [] : ['json' => $body]),
                'headers' => ['X-Conscribo-API-Version' => self::API_VERSION] + $headers,
                'timeout' => 15,
            ]);
            // Conscribo reports errors in the body, sometimes with a 200
            $data = $response->toArray(false);
        } catch (HttpException $e) {
            throw new ConscriboException('Conscribo could not be reached: ' . $e->getMessage(), previous: $e);
        }

        $errors = $data['responseMessages']['error'] ?? [];
        if ($errors !== [] || ($data['status'] ?? 200) >= 400 || $response->getStatusCode() >= 400) {
            $error = $errors[0] ?? [];
            throw new ConscriboException(sprintf(
                'Conscribo %s %s failed: %s %s',
                $method,
                $path,
                $error['code'] ?? 'HTTP ' . $response->getStatusCode(),
                $error['message'] ?? '',
            ));
        }

        return $data;
    }
}
