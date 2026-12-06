<?php

namespace App\Conscribo;

use App\Entity\User;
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
     * What Conscribo says about this account: by its relation number when it has one, otherwise
     * by its address.
     *
     * @throws ConscriboException
     */
    public function membershipFor(User $user): Membership
    {
        if ($user->conscriboCode !== null) {
            $relation = $this->client->findByCode($user->conscriboCode, $this->fields());

            return $relation === null ? new Membership(MemberStatus::Unknown) : $this->membership($relation);
        }

        return $this->membershipOf((string) $user->email);
    }

    /**
     * Everyone in the administration, in one go.
     *
     * @throws ConscriboException
     */
    public function all(): MemberList
    {
        $byEmail = $byCode = [];
        foreach ($this->client->all($this->fields()) as $relation) {
            $membership = $this->membership($relation);
            if ($membership->code !== null) {
                $byCode[$membership->code] = $membership;
            }
            $email = self::normalize((string) ($relation['email'] ?? ''));
            if ($email !== '') {
                $byEmail[$email][] = $membership;
            }
        }

        return new MemberList(array_map(Membership::best(...), $byEmail), $byCode);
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

        $code = trim((string) ($relation['code'] ?? ''));

        return new Membership($member ? MemberStatus::Member : MemberStatus::NotMember, $start, $end, $code === '' ? null : $code);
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
