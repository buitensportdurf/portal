<?php

namespace App\Tests\Conscribo;

use App\Conscribo\ConscriboClient;
use App\Conscribo\ConscriboException;
use Symfony\Component\HttpClient\MockHttpClient;

/**
 * Answers from a fixed list of relations, or fails like an unreachable Conscribo.
 */
class FakeConscriboClient extends ConscriboClient
{
    public int $calls = 0;

    /**
     * @param list<array<string, mixed>> $relations
     */
    public function __construct(
        private readonly array $relations = [],
        private readonly bool  $fails = false,
        bool                   $enabled = true,
        /** @var array<string, list<string>> relation numbers by group name */
        private readonly array $groups = [],
    ) {
        parent::__construct(new MockHttpClient(), $enabled ? 'durf' : '', 'u', 'p');
    }

    public static function member(string $email, string $start = '2020-01-01', ?string $end = null, ?string $code = null): array
    {
        return ['code' => $code ?? 'c-' . strtolower(trim($email)), 'email' => $email, 'startdatum_lid' => $start, 'einddatum_lid' => $end];
    }

    public function findByEmail(string $email, array $fields): array
    {
        $this->calls++;
        if ($this->fails) {
            throw new ConscriboException('Conscribo could not be reached');
        }

        return array_values(array_filter($this->relations, fn(array $r) => strcasecmp(trim($r['email'] ?? ''), trim($email)) === 0));
    }

    public function findByCode(string $code, array $fields): ?array
    {
        $this->calls++;
        if ($this->fails) {
            throw new ConscriboException('Conscribo could not be reached');
        }
        foreach ($this->relations as $relation) {
            if (($relation['code'] ?? null) === $code) {
                return $relation;
            }
        }

        return null;
    }

    public function groupMembers(string $name): array
    {
        if ($this->fails) {
            throw new ConscriboException('Conscribo could not be reached');
        }

        return $this->groups[$name] ?? throw new ConscriboException('No such group');
    }

    public function all(array $fields): array
    {
        $this->calls++;
        if ($this->fails) {
            throw new ConscriboException('Conscribo could not be reached');
        }

        return $this->relations;
    }
}
