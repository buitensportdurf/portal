<?php

namespace App\Conscribo;

use App\Entity\User;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Who is a member according to Durf's administration in Conscribo: the people in the members'
 * group whose start date is not in the future and whose end date has not passed. The group and the
 * date fields differ per administration, so they are configurable, and each can be left out.
 * Without a group the start date is required, if there is a field for it. With neither, everyone
 * in the administration counts as a member: archived former members are not in it.
 */
readonly class MemberDirectory
{
    public function __construct(
        private ConscriboClient $client,
        private ClockInterface  $clock,
        #[Autowire(env: 'CONSCRIBO_MEMBER_GROUP')]
        private string          $group = '',
        #[Autowire(env: 'CONSCRIBO_MEMBER_START_FIELD')]
        private string          $startField = '',
        #[Autowire(env: 'CONSCRIBO_MEMBER_END_FIELD')]
        private string          $endField = '',
        /** The field with someone's full name, for suggestions on the user activation page */
        #[Autowire(env: 'CONSCRIBO_NAME_FIELD')]
        private string          $nameField = '',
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
        return Membership::best($this->memberships($this->client->findByEmail($email, $this->fields())));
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

            return $relation === null ? new Membership(MemberStatus::Unknown) : $this->memberships([$relation])[0];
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
        $byEmail = $byCode = $people = [];
        $relations = $this->client->all([...$this->fields(), ...($this->nameField === '' ? [] : [$this->nameField])]);
        foreach ($this->memberships($relations) as $i => $membership) {
            $relation = $relations[$i];
            if ($membership->code !== null) {
                $byCode[$membership->code] = $membership;
            }
            $email = self::normalize((string) ($relation['email'] ?? ''));
            if ($email !== '') {
                $byEmail[$email][] = $membership;
            }
            $name = trim((string) ($relation[$this->nameField] ?? ''));
            // Masked, every name reads "Vertrouwelijk"
            if ($this->nameField !== '' && $name !== '' && $name !== 'Vertrouwelijk') {
                $people[] = new Person($name, $email, $membership);
            }
        }

        return new MemberList(array_map(Membership::best(...), $byEmail), $byCode, $people);
    }

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * @param list<array<string, mixed>> $relations
     * @return list<Membership> in the same order
     * @throws ConscriboException
     */
    private function memberships(array $relations): array
    {
        if ($relations === []) {
            return [];
        }
        $group = $this->group === '' ? null : array_fill_keys($this->client->groupMembers($this->group), true);

        return array_map(fn(array $relation) => $this->membership($relation, $group), $relations);
    }

    /**
     * @param array<string, mixed> $relation
     * @param array<string, true>|null $group the relation numbers in the members' group; null without a group
     */
    private function membership(array $relation, ?array $group): Membership
    {
        $code = trim((string) ($relation['code'] ?? ''));
        $inGroup = $group === null ? null : isset($group[$code]);
        // Plain dates, compared as text: a time zone could otherwise move the end date a day
        $today = $this->clock->now()->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d');
        $start = self::date($relation[$this->startField] ?? null);
        $end = self::date($relation[$this->endField] ?? null);
        $member = ($inGroup ?? ($this->startField === '' || $start !== null)) && ($start === null || $start <= $today) && ($end === null || $end >= $today);

        return new Membership($member ? MemberStatus::Member : MemberStatus::NotMember, $start, $end, $code === '' ? null : $code, $inGroup);
    }

    /**
     * A date as "Y-m-d", or null when empty: Conscribo gives that as null, "" or "0000-00-00",
     * and as "1111-11-11" when this user may not see the field.
     */
    private static function date(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || in_array($value, ['0000-00-00', '1111-11-11'], true)) {
            return null;
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private function fields(): array
    {
        return array_values(array_filter(['code', $this->startField, $this->endField], fn(string $field) => $field !== ''));
    }
}
