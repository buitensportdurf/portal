<?php

namespace App\Tests\Conscribo;

use App\Conscribo\ConscriboException;
use App\Conscribo\MemberDirectory;
use App\Conscribo\MemberStatus;
use App\Entity\User;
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

        return new MemberDirectory($client, new MockClock('2026-12-06 14:00'), startField: 'startdatum_lid', endField: 'einddatum_lid');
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
        yield 'start masked' => ['1111-11-11', null, MemberStatus::NotMember];
        yield 'start unreadable' => ['soon', null, MemberStatus::NotMember];
    }

    #[DataProvider('memberships')]
    public function testMembershipFollowsTheDates(?string $start, ?string $end, MemberStatus $expected): void
    {
        $directory = $this->directory([['email' => 'a@example.com', 'startdatum_lid' => $start, 'einddatum_lid' => $end]]);

        self::assertSame($expected, $directory->statusOf('a@example.com'));
    }

    /**
     * Like Durf's administration: a group, a start date and no end date.
     *
     * @param list<string> $group
     */
    private function groupDirectory(array $relations, array $group, string $name = 'Leden'): MemberDirectory
    {
        return new MemberDirectory(new FakeConscriboClient($relations, groups: ['Leden' => $group]), new MockClock('2026-12-06 14:00'), $name, 'datum_lid');
    }

    public function testMembershipFollowsTheGroup(): void
    {
        $directory = $this->groupDirectory([
            ['code' => '1', 'email' => 'in@example.com', 'datum_lid' => '2020-01-01'],
            ['code' => '2', 'email' => 'out@example.com', 'datum_lid' => '2020-01-01'],
            ['code' => '3', 'email' => 'undated@example.com', 'datum_lid' => null],
            ['code' => '4', 'email' => 'later@example.com', 'datum_lid' => '2027-01-01'],
        ], ['1', '3', '4']);

        self::assertSame(MemberStatus::Member, $directory->statusOf('in@example.com'));
        self::assertSame(MemberStatus::NotMember, $directory->statusOf('out@example.com'));
        self::assertFalse($directory->membershipOf('out@example.com')->inGroup);
        self::assertSame(MemberStatus::Member, $directory->statusOf('undated@example.com'));
        self::assertSame(MemberStatus::NotMember, $directory->statusOf('later@example.com'));
        self::assertSame(
            [MemberStatus::Member, MemberStatus::NotMember, MemberStatus::Member, MemberStatus::NotMember],
            array_values(array_map(fn($m) => $m->status, $directory->all()->byCode)),
        );
    }

    public function testOneGroupMemberAmongPeopleSharingAnAddressIsEnough(): void
    {
        $directory = $this->groupDirectory([
            ['code' => '1', 'email' => 'family@example.com', 'datum_lid' => '2020-01-01'],
            ['code' => '2', 'email' => 'family@example.com', 'datum_lid' => '2021-01-01'],
        ], ['2']);

        $membership = $directory->membershipOf('family@example.com');
        self::assertSame(MemberStatus::Member, $membership->status);
        self::assertTrue($membership->inGroup);
    }

    public function testWithoutGroupOrStartDateEveryoneInTheAdministrationIsAMember(): void
    {
        // Until the relation numbers are visible: archived former members are not in the search at all
        $directory = new MemberDirectory(new FakeConscriboClient([['code' => null, 'email' => 'a@example.com', 'datum_lid' => '1111-11-11']]), new MockClock('2026-12-23'));

        self::assertSame(MemberStatus::Member, $directory->statusOf('a@example.com'));
        self::assertSame(MemberStatus::Unknown, $directory->statusOf('b@example.com'));
        $list = $directory->all();
        self::assertSame([], $list->byCode);
        self::assertTrue($list->hasMembers());
    }

    public function testSuggestsPeopleWithASimilarName(): void
    {
        $directory = new MemberDirectory(new FakeConscriboClient([
            ['code' => null, 'email' => 'jeanet.j@example.com', 'weergavenaam' => 'Jeannet Jansen'],
            ['code' => null, 'email' => 'taken@example.com', 'weergavenaam' => 'Jeanet Jansen'],
            ['code' => null, 'email' => 'other@example.com', 'weergavenaam' => 'Jeanet Pietersen'],
            ['code' => null, 'email' => 'hidden@example.com', 'weergavenaam' => 'Vertrouwelijk'],
        ]), new MockClock('2026-12-23'), nameField: 'weergavenaam');
        $user = new User();
        $user->name = 'Jeanet Jansen';
        $user->email = 'jeanet@example.org';

        $found = $directory->all()->lookalikes($user, ['taken@example.com' => true]);

        self::assertSame(['Jeannet Jansen'], array_map(fn($p) => $p->name, $found));
        self::assertSame('jeanet.j@example.com', $found[0]->email);
    }

    public function testAMissingGroupIsAnErrorNotAnEmptyOne(): void
    {
        $this->expectException(ConscriboException::class);
        $this->groupDirectory([['code' => '1', 'email' => 'a@example.com']], [], 'Members')->all();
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
        self::assertSame(MemberStatus::Member, $directory->all()->byEmail['family@example.com']->status);
    }

    public function testTheListIsKeyedByLowerCaseAddressAndByRelationNumber(): void
    {
        $directory = $this->directory([
            ['code' => '7', 'email' => ' Lotte@Example.com ', 'startdatum_lid' => '2020-01-01', 'einddatum_lid' => null],
            ['code' => '8', 'email' => 'otto@example.com', 'startdatum_lid' => '2020-01-01', 'einddatum_lid' => '2021-01-01'],
            ['code' => '9', 'email' => '', 'startdatum_lid' => '2020-01-01', 'einddatum_lid' => null],
        ]);

        $list = $directory->all();

        self::assertSame(['lotte@example.com', 'otto@example.com'], array_keys($list->byEmail));
        self::assertSame(MemberStatus::NotMember, $list->byEmail['otto@example.com']->status);
        // People without an address can still be linked by number
        self::assertSame(['7', '8', '9'], array_map('strval', array_keys($list->byCode)));
        self::assertSame('7', $list->byEmail['lotte@example.com']->code);
    }

    public function testASharedAddressGivesNoRelationNumber(): void
    {
        $directory = $this->directory([
            ['code' => '1', 'email' => 'family@example.com', 'startdatum_lid' => '2020-01-01', 'einddatum_lid' => null],
            ['code' => '2', 'email' => 'family@example.com', 'startdatum_lid' => '2021-01-01', 'einddatum_lid' => null],
        ]);

        self::assertNull($directory->membershipOf('family@example.com')->code);
        self::assertNull($directory->all()->byEmail['family@example.com']->code);
    }

    public function testFindsALinkedAccountByRelationNumber(): void
    {
        $directory = $this->directory([
            ['code' => '42', 'email' => 'private@example.com', 'startdatum_lid' => '2020-01-01', 'einddatum_lid' => null],
        ]);
        $user = new User();
        $user->email = 'work@example.com';
        $user->conscriboCode = '42';

        self::assertSame(MemberStatus::Member, $directory->membershipFor($user)->status);
        self::assertSame(MemberStatus::Member, $directory->all()->find($user)?->status);

        $user->conscriboCode = '43';
        self::assertSame(MemberStatus::Unknown, $directory->membershipFor($user)->status);
        self::assertNull($directory->all()->find($user));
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
