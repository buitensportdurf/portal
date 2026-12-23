<?php

namespace App\Conscribo;

use App\Entity\User;

/**
 * What one run of MemberSync did, or would do on a dry run.
 */
class MemberSyncReport
{
    /** Active member accounts compared with Conscribo */
    public int $checked = 0;

    /** @var list<User> membership ended or address unknown: switched off */
    public array $switchedOff = [];

    /** @var list<User> would have been switched off, but too many at once */
    public array $blocked = [];

    /** @var list<User> not a member, but they manage accounts, so left on */
    public array $keptManagers = [];

    /** @var list<User> not a member, left on because switching off is off (CONSCRIBO_SWITCH_OFF) */
    public array $notMembers = [];

    /** @var list<array{user: User, code: string}> linked to their relation number, found by address */
    public array $linked = [];

    /** @var list<User> no email address to look up */
    public array $noEmail = [];

    /** @var list<User> switched off earlier, a member again: switched back on */
    public array $switchedOn = [];

    /** @var list<User> confirmed registrations that turned out to be members: activated */
    public array $activated = [];

    public function __construct(
        public readonly bool       $dryRun,
        public readonly MemberList $members = new MemberList(),
        /** Whether this run switches accounts off (CONSCRIBO_SWITCH_OFF) */
        public readonly bool       $switchOff = false,
    ) {}

    /**
     * What Conscribo says about this account; null when it is not in Conscribo.
     */
    public function membershipOf(User $user): ?Membership
    {
        return $this->members->find($user);
    }

    /**
     * Who this account might be in Conscribo, by name, when its address is not there.
     *
     * @return list<Person>
     */
    public function lookalikes(User $user): array
    {
        if ($this->membershipOf($user) !== null) {
            return [];
        }
        $this->taken ??= array_fill_keys(array_filter(array_map(
            fn(User $u) => MemberDirectory::normalize((string) $u->email),
            $this->accounts,
        )), true);

        return $this->members->lookalikes($user, $this->taken);
    }

    /** @var list<User> every account compared, to leave their addresses out of suggestions */
    public array $accounts = [];

    /** @var array<string, true>|null */
    private ?array $taken = null;

    /**
     * Whether the committee should hear about this run. Managers kept on and non-members left on
     * are listed when there is news, but are no reason for an email every night by themselves; the
     * user activation page lists the non-members.
     */
    public function hasNews(): bool
    {
        return $this->switchedOff !== [] || $this->blocked !== [] || $this->switchedOn !== [] || $this->activated !== [];
    }
}
