<?php

namespace App\Conscribo;

use DateTimeZone;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Who is a member according to Durf's administration in Conscribo. Membership is read from a
 * start and an end date field; their names differ per administration, so they are configurable.
 */
readonly class MemberDirectory
{
    public function __construct(
        private ConscriboClient $client,
        private ClockInterface  $clock,
        #[Autowire(env: 'CONSCRIBO_MEMBER_START_FIELD')]
        private string          $startField = 'startdatum_lid',
        #[Autowire(env: 'CONSCRIBO_MEMBER_END_FIELD')]
        private string          $endField = 'einddatum_lid',
    ) {}

    public function isEnabled(): bool
    {
        return $this->client->isEnabled();
    }

    /**
     * @throws ConscriboException
     */
    public function statusOf(string $email): MemberStatus
    {
        return $this->membershipOf($email)->status;
    }

    /**
     * @throws ConscriboException
     */
    public function membershipOf(string $email): Membership
    {
        return Membership::best(array_map(
            $this->membership(...),
            $this->client->findByEmail($email, $this->fields()),
        ));
    }

    /**
     * The membership of every address in the administration, keyed by the address in lower case.
     * Addresses that are not in it are not in the list.
     *
     * @return array<string, Membership>
     * @throws ConscriboException
     */
    public function allMemberships(): array
    {
        $byEmail = [];
        foreach ($this->client->allWithEmail($this->fields()) as $relation) {
            $email = self::normalize((string) ($relation['email'] ?? ''));
            if ($email !== '') {
                $byEmail[$email][] = $this->membership($relation);
            }
        }

        return array_map(Membership::best(...), $byEmail);
    }

    /**
     * @return array<string, MemberStatus>
     * @throws ConscriboException
     */
    public function allStatuses(): array
    {
        return array_map(fn(Membership $m) => $m->status, $this->allMemberships());
    }

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * @param array<string, mixed> $relation
     */
    private function membership(array $relation): Membership
    {
        // Plain dates, compared as text: a time zone could otherwise move the end date a day
        $today = $this->clock->now()->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d');
        $start = self::date($relation[$this->startField] ?? null);
        $end = self::date($relation[$this->endField] ?? null);
        $member = $start !== null && $start <= $today && ($end === null || $end >= $today);

        return new Membership($member ? MemberStatus::Member : MemberStatus::NotMember, $start, $end);
    }

    /**
     * A date as "Y-m-d", or null when empty: Conscribo gives that as null, "" or "0000-00-00".
     */
    private static function date(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || $value === '0000-00-00') {
            return null;
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private function fields(): array
    {
        return ['code', $this->startField, $this->endField];
    }
}
