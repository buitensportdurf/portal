<?php

namespace App\Conscribo;

enum MemberStatus
{
    /** In the members' group, and the membership has started and not ended (the end date itself still counts) */
    case Member;
    /** In the administration, but not in the members' group, or the membership has ended or starts later */
    case NotMember;
    /** No person with this email address in the administration */
    case Unknown;

    /**
     * One address can belong to several people (a family sharing one); one member among them is enough.
     *
     * @param list<self> $statuses
     */
    public static function best(array $statuses): self
    {
        return match (true) {
            in_array(self::Member, $statuses, true) => self::Member,
            in_array(self::NotMember, $statuses, true) => self::NotMember,
            default => self::Unknown,
        };
    }
}
