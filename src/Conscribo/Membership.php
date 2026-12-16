<?php

namespace App\Conscribo;

/**
 * What Conscribo says about one email address: the status, and what it is based on, so an
 * admin can see why someone does or does not count as a member.
 */
final readonly class Membership
{
    public function __construct(
        public MemberStatus $status,
        /** "Y-m-d", or null when empty */
        public ?string      $start = null,
        public ?string      $end = null,
        /** The relation number, when the membership is that of one person */
        public ?string      $code = null,
        /** Whether they are in the members' group; null when that is not checked */
        public ?bool        $inGroup = null,
    ) {}

    /**
     * One address can belong to several people (a family sharing one); one member among them is
     * enough. Otherwise the most recent membership tells the story best.
     *
     * @param list<self> $memberships
     */
    public static function best(array $memberships): self
    {
        $status = MemberStatus::best(array_map(fn(self $m) => $m->status, $memberships));
        $candidates = array_filter($memberships, fn(self $m) => $m->status === $status);
        usort($candidates, fn(self $a, self $b) => [$b->end ?? '9999', $b->start ?? ''] <=> [$a->end ?? '9999', $a->start ?? '']);

        $best = $candidates[0] ?? new self(MemberStatus::Unknown);

        // Several people share the address: which one this account is, nobody knows
        return count($memberships) > 1 ? new self($best->status, $best->start, $best->end, inGroup: $best->inGroup) : $best;
    }
}
