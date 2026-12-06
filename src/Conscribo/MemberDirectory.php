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
        return MemberStatus::best(array_map(
            $this->status(...),
            $this->client->findByEmail($email, $this->fields()),
        ));
    }

    /**
     * The status of every address in the administration, keyed by the address in lower case.
     * Addresses that are not in it are Unknown.
     *
     * @return array<string, MemberStatus>
     * @throws ConscriboException
     */
    public function allStatuses(): array
    {
        $byEmail = [];
        foreach ($this->client->allWithEmail($this->fields()) as $relation) {
            $email = self::normalize((string) ($relation['email'] ?? ''));
            if ($email !== '') {
                $byEmail[$email][] = $this->status($relation);
            }
        }

        return array_map(MemberStatus::best(...), $byEmail);
    }

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * @param array<string, mixed> $relation
     */
    private function status(array $relation): MemberStatus
    {
        // Plain dates, compared as text: a time zone could otherwise move the end date a day
        $today = $this->clock->now()->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d');
        $start = self::date($relation[$this->startField] ?? null);
        $end = self::date($relation[$this->endField] ?? null);

        if ($start === null || $start > $today || ($end !== null && $end < $today)) {
            return MemberStatus::NotMember;
        }

        return MemberStatus::Member;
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
