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
     * @param list<Person> $people everyone with a name, for suggestions
     */
    public function __construct(
        public array $byEmail = [],
        public array $byCode = [],
        public array $people = [],
    ) {}

    /**
     * People in Conscribo whose name resembles the account's, best matches first; for an account
     * whose address is not there. Leaves out people whose address is in use by another account.
     *
     * @param array<string, true> $taken addresses of accounts, in lower case
     * @return list<Person>
     */
    public function lookalikes(User $user, array $taken = []): array
    {
        $found = [];
        foreach ($this->people as $person) {
            $match = NameMatcher::compare((string) $user->name, $person->name);
            if ($match !== null && !isset($taken[MemberDirectory::normalize($person->email)])) {
                $found[] = [$match->value, $person];
            }
        }
        usort($found, fn(array $a, array $b) => [$a[0], $a[1]->name] <=> [$b[0], $b[1]->name]);

        return array_slice(array_column($found, 1), 0, 3);
    }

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
