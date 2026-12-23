<?php

namespace App\Conscribo;

use App\Entity\User;

/**
 * Everyone in the administration at one moment, to compare all accounts with in one go.
 */
final readonly class MemberList
{
    /**
     * @param array<string, Membership> $byEmail by address in lower case; several people can share one
     * @param array<string, Membership> $byCode by relation number
     */
    public function __construct(
        public array $byEmail = [],
        public array $byCode = [],
    ) {}

    /**
     * What Conscribo says about this account: by its relation number when it has one, otherwise
     * by its address. Null when it is not in Conscribo.
     */
    public function find(User $user): ?Membership
    {
        if ($user->conscriboCode !== null) {
            return $this->byCode[$user->conscriboCode] ?? null;
        }

        return $this->byEmail[MemberDirectory::normalize((string) $user->email)] ?? null;
    }

    public function hasMembers(): bool
    {
        foreach ([...array_values($this->byCode), ...array_values($this->byEmail)] as $membership) {
            if ($membership->status === MemberStatus::Member) {
                return true;
            }
        }

        return false;
    }
}
