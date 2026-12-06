<?php

namespace App\Tests\Conscribo;

use App\Conscribo\MemberDirectory;
use App\Conscribo\MemberStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

class MemberDirectoryTest extends TestCase
{
    /**
     * A client that answers with these relations, whatever is asked.
     *
     * @param list<array<string, mixed>> $relations
     */
    private function directory(array $relations): MemberDirectory
    {
        $client = new FakeConscriboClient($relations);

        return new MemberDirectory($client, new MockClock('2026-12-06 14:00'));
    }

    public static function memberships(): iterable
    {
        yield 'started, no end' => ['2020-01-01', null, MemberStatus::Member];
        yield 'empty end as zeros' => ['2020-01-01', '0000-00-00', MemberStatus::Member];
        yield 'empty end as text' => ['2020-01-01', '', MemberStatus::Member];
        yield 'ends later' => ['2020-01-01', '2027-12-31', MemberStatus::Member];
        yield 'ends today' => ['2020-01-01', '2026-12-06', MemberStatus::Member];
        yield 'starts today' => ['2026-12-06', null, MemberStatus::Member];
        yield 'ended yesterday' => ['2020-01-01', '2026-12-05', MemberStatus::NotMember];
        yield 'starts tomorrow' => ['2026-12-07', null, MemberStatus::NotMember];
        yield 'never started' => [null, null, MemberStatus::NotMember];
        yield 'start unreadable' => ['soon', null, MemberStatus::NotMember];
    }

    #[DataProvider('memberships')]
    public function testMembershipFollowsTheDates(?string $start, ?string $end, MemberStatus $expected): void
    {
        $directory = $this->directory([['email' => 'a@example.com', 'startdatum_lid' => $start, 'einddatum_lid' => $end]]);

        self::assertSame($expected, $directory->statusOf('a@example.com'));
    }

    public function testAnUnknownAddressIsUnknown(): void
    {
        self::assertSame(MemberStatus::Unknown, $this->directory([])->statusOf('a@example.com'));
    }

    public function testOneMemberAmongPeopleSharingAnAddressIsEnough(): void
    {
        $directory = $this->directory([
            ['email' => 'family@example.com', 'startdatum_lid' => '2010-01-01', 'einddatum_lid' => '2015-01-01'],
            ['email' => 'Family@example.com', 'startdatum_lid' => '2016-01-01', 'einddatum_lid' => null],
        ]);

        self::assertSame(MemberStatus::Member, $directory->statusOf('family@example.com'));
        self::assertSame(['family@example.com' => MemberStatus::Member], $directory->allStatuses());
    }

    public function testAllStatusesAreKeyedByLowerCaseAddress(): void
    {
        $directory = $this->directory([
            ['email' => ' Lotte@Example.com ', 'startdatum_lid' => '2020-01-01', 'einddatum_lid' => null],
            ['email' => 'otto@example.com', 'startdatum_lid' => '2020-01-01', 'einddatum_lid' => '2021-01-01'],
        ]);

        self::assertSame(
            ['lotte@example.com' => MemberStatus::Member, 'otto@example.com' => MemberStatus::NotMember],
            $directory->allStatuses(),
        );
    }

    public function testShowsTheMostRecentMembershipOfAnAddress(): void
    {
        $directory = $this->directory([
            ['email' => 'otto@example.com', 'startdatum_lid' => '2010-01-01', 'einddatum_lid' => '2012-01-01'],
            ['email' => 'otto@example.com', 'startdatum_lid' => '2018-01-01', 'einddatum_lid' => '2025-06-30'],
        ]);

        $membership = $directory->membershipOf('otto@example.com');

        self::assertSame(MemberStatus::NotMember, $membership->status);
        self::assertSame(['2018-01-01', '2025-06-30'], [$membership->start, $membership->end]);
    }
}
