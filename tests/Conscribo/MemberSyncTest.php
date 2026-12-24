<?php

namespace App\Tests\Conscribo;

use App\Conscribo\ConscriboException;
use App\Conscribo\MemberDirectory;
use App\Conscribo\MemberSync;
use App\Entity\User;
use App\Repository\Security\RememberMeTokenRepository;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Role\RoleHierarchy;

class MemberSyncTest extends TestCase
{
    /** @var list<User> */
    private array $loggedOut = [];
    private int $flushes = 0;

    /**
     * @param list<User> $users
     * @param list<array<string, mixed>> $relations
     */
    private function sync(array $users, array $relations, bool $fails = false, bool $switchOff = true): MemberSync
    {
        $repository = $this->createStub(UserRepository::class);
        $repository->method('findForMemberCheck')->willReturn(array_values(array_filter($users, fn(User $user) => !$user->guest || $user->membershipEndedAt !== null)));
        $tokens = $this->createStub(RememberMeTokenRepository::class);
        $tokens->method('deleteForUser')->willReturnCallback(function (User $user) {
            $this->loggedOut[] = $user;
            return 1;
        });
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('flush')->willReturnCallback(function () { $this->flushes++; });
        $clock = new MockClock('2026-12-06 04:30', date_default_timezone_get());

        return new MemberSync(
            new MemberDirectory(new FakeConscriboClient($relations, $fails), $clock, startField: 'startdatum_lid', endField: 'einddatum_lid'),
            $repository,
            $tokens,
            $em,
            new RoleHierarchy(['ROLE_ADMIN' => ['ROLE_ADMIN_USER']]),
            new ArrayAdapter(),
            $clock,
            $switchOff,
        );
    }

    private static function user(string $email, bool $enabled = true, array $roles = []): User
    {
        $user = new User();
        $user->username = strtok($email, '@');
        $user->name = ucfirst($user->username);
        $user->email = $email;
        $user->enabled = $enabled;
        $user->setRoles($roles);

        return $user;
    }

    /**
     * Enough members that switching off one or two stays under the safety cap.
     *
     * @return array{list<User>, list<array<string, mixed>>}
     */
    private static function members(int $count): array
    {
        $users = $relations = [];
        for ($i = 1; $i <= $count; $i++) {
            $users[] = self::user("member$i@example.com");
            $relations[] = FakeConscriboClient::member("member$i@example.com");
        }

        return [$users, $relations];
    }

    public function testSwitchesOffAnEndedMembershipAndLogsTheDevicesOut(): void
    {
        [$users, $relations] = self::members(3);
        $ended = self::user('Otto@Example.com');
        $relations[] = FakeConscriboClient::member('otto@example.com', end: '2026-06-30');

        $report = $this->sync([...$users, $ended], $relations)->sync();

        self::assertSame([$ended], $report->switchedOff);
        self::assertSame(4, $report->checked);
        self::assertTrue($ended->isFormerMember());
        self::assertEquals(new DateTimeImmutable('2026-12-06 04:30'), $ended->membershipEndedAt);
        self::assertSame([$ended], $this->loggedOut);
        self::assertTrue($users[0]->enabled);
    }

    public function testSwitchesOffAnAddressThatIsNotInConscribo(): void
    {
        [$users, $relations] = self::members(3);
        $gone = self::user('gone@example.com');

        $report = $this->sync([...$users, $gone], $relations)->sync();

        self::assertSame([$gone], $report->switchedOff);
    }

    public function testSwitchesAMemberAgainBackOn(): void
    {
        [$users, $relations] = self::members(2);
        $back = self::user('back@example.com');
        $back->endMembership(new DateTimeImmutable('2026-01-01'));
        $relations[] = FakeConscriboClient::member('back@example.com', start: '2026-11-01');

        $report = $this->sync([...$users, $back], $relations)->sync();

        self::assertSame([$back], $report->switchedOn);
        self::assertFalse($back->guest);
        self::assertNull($back->membershipEndedAt);
    }

    public function testActivatesAConfirmedRegistrationOfAMember(): void
    {
        [$users, $relations] = self::members(2);
        $confirmed = self::user('new@example.com', enabled: false);
        $confirmed->emailConfirmedAt = new DateTimeImmutable('2026-12-01');
        $unconfirmed = self::user('unconfirmed@example.com', enabled: false);
        $relations[] = FakeConscriboClient::member('new@example.com');
        $relations[] = FakeConscriboClient::member('unconfirmed@example.com');

        $report = $this->sync([...$users, $confirmed, $unconfirmed], $relations)->sync();

        self::assertSame([$confirmed], $report->activated);
        self::assertTrue($confirmed->enabled);
        // Anyone can register with someone else's address; without the click it proves nothing
        self::assertFalse($unconfirmed->enabled);
    }

    public function testLeavesAnAccountSwitchedOffByAnAdminAlone(): void
    {
        [$users, $relations] = self::members(2);
        $blockedByAdmin = self::user('member1@example.com', enabled: false);
        $blockedByAdmin->emailConfirmedAt = null;

        $report = $this->sync([...$users, $blockedByAdmin], $relations)->sync();

        self::assertFalse($blockedByAdmin->enabled);
        self::assertSame([], $report->switchedOn);
        self::assertSame([], $report->activated);
    }

    public function testLeavesExemptAccountsAlone(): void
    {
        [$users, $relations] = self::members(2);
        $honorary = self::user('honorary@example.com');
        $honorary->membershipCheckExempt = true;

        $report = $this->sync([...$users, $honorary], $relations)->sync();

        self::assertTrue($honorary->enabled);
        self::assertSame(2, $report->checked);
    }

    public function testOnlyReportsPeopleWhoManageAccounts(): void
    {
        [$users, $relations] = self::members(2);
        $admin = self::user('admin@example.com', roles: ['ROLE_ADMIN']);

        $report = $this->sync([...$users, $admin], $relations)->sync();

        self::assertTrue($admin->enabled);
        self::assertSame([$admin], $report->keptManagers);
        self::assertFalse($report->hasNews());
    }

    public function testDoesNotCheckAccountsWithoutEmail(): void
    {
        [$users, $relations] = self::members(2);
        $old = self::user('old@example.com');
        $old->email = null;

        $report = $this->sync([...$users, $old], $relations)->sync();

        self::assertTrue($old->enabled);
        self::assertSame([$old], $report->noEmail);
    }

    public function testSwitchesNobodyOffWhenTooManyWouldGoAtOnce(): void
    {
        [$users, $relations] = self::members(10);
        // 6 of 16 is more than both the 5 always allowed and 10%
        $leaving = array_map(fn(int $i) => self::user("gone$i@example.com"), range(1, 6));

        $report = $this->sync([...$users, ...$leaving], $relations)->sync();

        self::assertSame([], $report->switchedOff);
        self::assertSame($leaving, $report->blocked);
        self::assertFalse($leaving[0]->guest);
        self::assertTrue($report->hasNews());
    }

    public function testForceSwitchesThemOffAnyway(): void
    {
        [$users, $relations] = self::members(10);
        $leaving = array_map(fn(int $i) => self::user("gone$i@example.com"), range(1, 6));

        $report = $this->sync([...$users, ...$leaving], $relations)->sync(force: true);

        self::assertCount(6, $report->switchedOff);
        self::assertTrue($leaving[0]->guest);
    }

    public function testADryRunChangesNothing(): void
    {
        [$users, $relations] = self::members(3);
        $ended = self::user('otto@example.com');

        $report = $this->sync([...$users, $ended], $relations)->sync(dryRun: true);

        self::assertSame([$ended], $report->switchedOff);
        self::assertFalse($ended->guest);
        self::assertSame(0, $this->flushes);
        self::assertSame([], $this->loggedOut);
    }

    public function testChangesNothingWhenConscriboListsNoMembers(): void
    {
        // A wrong field name makes everyone a non-member
        $user = self::user('member@example.com');

        try {
            $this->sync([$user], [['email' => 'member@example.com']])->sync(force: true);
            self::fail('Expected the sync to stop');
        } catch (ConscriboException) {
        }
        self::assertFalse($user->guest);
        self::assertSame(0, $this->flushes);
    }

    public function testChangesNothingWhenConscriboFails(): void
    {
        $user = self::user('member@example.com');

        $this->expectException(ConscriboException::class);
        try {
            $this->sync([$user], [], fails: true)->sync();
        } finally {
            self::assertFalse($user->guest);
        }
    }

    public function testLeavesGuestsAlone(): void
    {
        [$users, $relations] = self::members(2);
        // A guest who signed up for an event, with the address of a member: not their account to upgrade
        $guest = self::user('member1@example.com');
        $guest->guest = true;

        $report = $this->sync([...$users, $guest], $relations)->sync();

        self::assertSame(2, $report->checked);
        self::assertSame([], $report->switchedOn);
        self::assertTrue($guest->guest);
    }

    public function testLeavesAFormerMemberWhoIsStillNoMemberAlone(): void
    {
        [$users, $relations] = self::members(2);
        $former = self::user('former@example.com');
        $former->endMembership(new DateTimeImmutable('2026-01-01'));

        $report = $this->sync([...$users, $former], $relations)->sync();

        self::assertSame(2, $report->checked);
        self::assertSame([], $report->switchedOff);
        self::assertSame([], $this->loggedOut);
        self::assertTrue($former->isFormerMember());
    }

    public function testWithSwitchingOffOffItOnlyListsNonMembers(): void
    {
        [$users, $relations] = self::members(3);
        $ended = self::user('otto@example.com');
        $relations[] = FakeConscriboClient::member('otto@example.com', end: '2026-06-30');
        $gone = self::user('gone@example.com');
        $admin = self::user('admin@example.com', roles: ['ROLE_ADMIN']);

        $report = $this->sync([...$users, $ended, $gone, $admin], $relations, switchOff: false)->sync();

        self::assertSame([$ended, $gone, $admin], $report->notMembers);
        self::assertSame([], $report->switchedOff);
        self::assertFalse($ended->guest);
        self::assertFalse($gone->guest);
        self::assertSame([], $this->loggedOut);
        self::assertFalse($report->switchOff);
        // Listed on the user activation page; no email every night about the same people
        self::assertFalse($report->hasNews());
    }

    public function testTheReportShowsTheDatesFromConscribo(): void
    {
        [$users, $relations] = self::members(2);
        $ended = self::user('otto@example.com');
        $gone = self::user('gone@example.com');
        $relations[] = FakeConscriboClient::member('otto@example.com', start: '2019-03-01', end: '2026-06-30');

        $report = $this->sync([...$users, $ended, $gone], $relations, switchOff: false)->sync();

        self::assertSame(['2019-03-01', '2026-06-30'], [$report->membershipOf($ended)->start, $report->membershipOf($ended)->end]);
        self::assertNull($report->membershipOf($gone));
    }

    public function testWithSwitchingOffOffItStillActivatesMembers(): void
    {
        [$users, $relations] = self::members(2);
        $confirmed = self::user('new@example.com', enabled: false);
        $confirmed->emailConfirmedAt = new DateTimeImmutable('2026-12-01');
        $relations[] = FakeConscriboClient::member('new@example.com');

        $report = $this->sync([...$users, $confirmed], $relations, switchOff: false)->sync();

        self::assertSame([$confirmed], $report->activated);
        self::assertTrue($confirmed->enabled);
    }

    public function testChecksALinkedAccountByRelationNumber(): void
    {
        [$users, $relations] = self::members(3);
        // A different address in Conscribo than in the portal, linked by hand
        $linked = self::user('work@example.com');
        $linked->conscriboCode = '42';
        $relations[] = FakeConscriboClient::member('private@example.com', end: '2026-06-30', code: '42');

        $report = $this->sync([...$users, $linked], $relations)->sync();

        self::assertSame([$linked], $report->switchedOff);
        self::assertSame('2026-06-30', $report->membershipOf($linked)->end);
    }

    public function testAWrongRelationNumberCountsAsNotFound(): void
    {
        [$users, $relations] = self::members(3);
        // Linked to a number that does not exist, even though the address would match
        $typo = self::user('member1@example.com');
        $typo->conscriboCode = '999';

        $report = $this->sync([$typo, ...array_slice($users, 1)], $relations, switchOff: false)->sync();

        self::assertSame([$typo], $report->notMembers);
        self::assertNull($report->membershipOf($typo));
    }

    public function testRemembersTheRelationNumberOfAnAddressThatMatchesOnePerson(): void
    {
        [$users, $relations] = self::members(2);

        $this->sync($users, $relations)->sync();

        self::assertSame('c-member1@example.com', $users[0]->conscriboCode);
    }

    public function testRemembersNoRelationNumberForASharedAddress(): void
    {
        [$users, $relations] = self::members(2);
        $family = self::user('family@example.com');
        $relations[] = FakeConscriboClient::member('family@example.com', code: '1');
        $relations[] = FakeConscriboClient::member('family@example.com', code: '2');

        $report = $this->sync([...$users, $family], $relations)->sync();

        self::assertNull($family->conscriboCode);
        self::assertTrue($family->enabled);
        self::assertNotContains($family, array_column($report->linked, 'user'));
    }

    public function testADryRunRemembersNoRelationNumbers(): void
    {
        [$users, $relations] = self::members(2);

        $report = $this->sync($users, $relations)->sync(dryRun: true);

        self::assertCount(2, $report->linked);
        self::assertNull($users[0]->conscriboCode);
    }

    public function testActivatesARegistrationAnAdminLinked(): void
    {
        [$users, $relations] = self::members(2);
        $pending = self::user('other@example.com', enabled: false);
        $pending->conscriboCode = '42';
        $relations[] = FakeConscriboClient::member('private@example.com', code: '42');

        $report = $this->sync([...$users, $pending], $relations)->sync();

        self::assertSame([$pending], $report->activated);
        self::assertTrue($pending->enabled);
    }

    public function testRecordsThatTheNightlyCheckActivated(): void
    {
        [$users, $relations] = self::members(2);
        $confirmed = self::user('new@example.com', enabled: false);
        $confirmed->emailConfirmedAt = new DateTimeImmutable('2026-12-01');
        $relations[] = FakeConscriboClient::member('new@example.com');

        $this->sync([...$users, $confirmed], $relations)->sync();

        self::assertSame(\App\Entity\ActivationMethod::Sync, $confirmed->activatedBy);
        self::assertEquals(new DateTimeImmutable('2026-12-06 04:30'), $confirmed->activatedAt);
    }
}
