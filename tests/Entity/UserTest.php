<?php

namespace App\Tests\Entity;

use App\Entity\EmailNotification;
use App\Entity\Group;
use App\Entity\Language;
use App\Entity\PushNotification;
use App\Entity\User;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

class UserTest extends TestCase
{
    private function createUser(): User
    {
        $user = new User();
        $user->username = 'testuser';
        $user->name = 'Test User';
        $user->password = 'hashed';

        return $user;
    }

    // --- Push notifications ---

    public function testPushNotificationsAreOffByDefault(): void
    {
        $user = $this->createUser();

        self::assertSame([], $user->pushNotifications);
        self::assertFalse($user->wantsPush(PushNotification::Reminder));
        self::assertFalse($user->wantsPush(PushNotification::EventChanged));
    }

    public function testTurningOnOnePushNotification(): void
    {
        $user = $this->createUser();
        $user->pushNotifications = [PushNotification::EventChanged];

        self::assertSame([PushNotification::EventChanged], $user->pushNotifications);
        self::assertTrue($user->wantsPush(PushNotification::EventChanged));
        self::assertFalse($user->wantsPush(PushNotification::Reminder));
    }

    // --- Email notifications ---

    public function testAllEmailNotificationsAreOnByDefault(): void
    {
        $user = $this->createUser();
        self::assertSame(EmailNotification::cases(), $user->emailNotifications);
        self::assertTrue($user->wantsEmail(EmailNotification::Reminder));
    }

    public function testSwitchingEmailNotificationsOff(): void
    {
        $user = $this->createUser();
        $user->emailNotifications = [EmailNotification::EventChanged];

        self::assertSame([EmailNotification::EventChanged], $user->emailNotifications);
        self::assertTrue($user->wantsEmail(EmailNotification::EventChanged));
        self::assertFalse($user->wantsEmail(EmailNotification::Reminder));
        self::assertFalse($user->wantsEmail(EmailNotification::SubscriptionConfirmed));
    }

    // --- Roles ---

    public function testDefaultRolesIncludeRoleUser(): void
    {
        $user = $this->createUser();
        self::assertContains('ROLE_USER', $user->getRoles());
    }

    public function testSetRolesAddsToExisting(): void
    {
        $user = $this->createUser();
        $user->setRoles(['ROLE_ADMIN']);

        self::assertContains('ROLE_ADMIN', $user->getRoles());
        self::assertContains('ROLE_USER', $user->getRoles());
    }

    public function testRawRolesDoNotIncludeRoleUser(): void
    {
        $user = $this->createUser();
        self::assertNotContains('ROLE_USER', $user->getRawRoles());
    }

    public function testGroupRolesAreMerged(): void
    {
        $user = $this->createUser();
        $group = new Group();
        $group->name = 'Event Managers';
        $group->roles = ['ROLE_EVENT_EDIT'];
        $user->addGroup($group);

        self::assertContains('ROLE_EVENT_EDIT', $user->getRoles());
        self::assertContains('ROLE_USER', $user->getRoles());
    }

    public function testRolesAreUnique(): void
    {
        $user = $this->createUser();
        $user->setRoles(['ROLE_USER', 'ROLE_USER', 'ROLE_ADMIN']);

        $roles = $user->getRoles();
        self::assertSame(count($roles), count(array_unique($roles)));
    }

    public function testMultipleGroupRolesMerged(): void
    {
        $user = $this->createUser();

        $group1 = new Group();
        $group1->name = 'Group 1';
        $group1->roles = ['ROLE_EVENT_EDIT'];

        $group2 = new Group();
        $group2->name = 'Group 2';
        $group2->roles = ['ROLE_ADMIN_USER'];

        $user->addGroup($group1);
        $user->addGroup($group2);

        $roles = $user->getRoles();
        self::assertContains('ROLE_EVENT_EDIT', $roles);
        self::assertContains('ROLE_ADMIN_USER', $roles);
        self::assertContains('ROLE_USER', $roles);
    }

    // --- Guest Flag ---

    public function testNotGuestByDefault(): void
    {
        $user = $this->createUser();
        self::assertFalse($user->guest);
    }

    public function testCanBeSetAsGuest(): void
    {
        $user = $this->createUser();
        $user->guest = true;
        self::assertTrue($user->guest);
    }

    // --- Enabled / Active ---

    public function testEnabledByDefault(): void
    {
        $user = $this->createUser();
        self::assertTrue($user->enabled);
        self::assertTrue($user->isActive());
    }

    public function testCanBeDisabled(): void
    {
        $user = $this->createUser();
        $user->enabled = false;
        self::assertFalse($user->enabled);
        self::assertFalse($user->isActive());
    }

    // --- Identity ---

    public function testGetUserIdentifier(): void
    {
        $user = $this->createUser();
        self::assertSame('testuser', $user->getUserIdentifier());
    }

    public function testToString(): void
    {
        $user = $this->createUser();
        self::assertSame('Test User', (string) $user);
    }

    // --- Email ---

    public function testEmailNullByDefault(): void
    {
        $user = $this->createUser();
        self::assertNull($user->email);
    }

    public function testSetEmail(): void
    {
        $user = $this->createUser();
        $user->email = 'test@example.com';
        self::assertSame('test@example.com', $user->email);
    }

    // --- API Key ---

    public function testApiKeyNullByDefault(): void
    {
        $user = $this->createUser();
        self::assertNull($user->apiKey);
    }

    public function testSetApiKey(): void
    {
        $user = $this->createUser();
        $user->apiKey = 'abc123';
        self::assertSame('abc123', $user->apiKey);
    }

    // --- Groups ---

    public function testGroupsEmptyByDefault(): void
    {
        $user = $this->createUser();
        self::assertCount(0, $user->getGroups());
    }

    public function testAddGroupIdempotent(): void
    {
        $user = $this->createUser();
        $group = new Group();
        $group->name = 'Test';
        $group->roles = [];

        $user->addGroup($group);
        $user->addGroup($group);

        self::assertCount(1, $user->getGroups());
    }

    public function testRemoveGroup(): void
    {
        $user = $this->createUser();
        $group = new Group();
        $group->name = 'Test';
        $group->roles = [];

        $user->addGroup($group);
        $user->removeGroup($group);

        self::assertCount(0, $user->getGroups());
    }

    // --- EraseCredentials ---

    public function testEraseCredentials(): void
    {
        $user = $this->createUser();
        $user->eraseCredentials();
        $this->addToAssertionCount(1); // no-op, just ensure it doesn't throw
    }

    // --- Session serialization ---

    public function testSessionKeepsOnlyIdUsernameAndPasswordChecksum(): void
    {
        $user = $this->createUser();
        new \ReflectionProperty(User::class, 'id')->setValue($user, $id = new Ulid());
        $user->locale = Language::Nl;

        $restored = unserialize(serialize($user));

        self::assertTrue($id->equals($restored->id));
        self::assertSame('testuser', $restored->getUserIdentifier());
        self::assertSame(hash('crc32c', 'hashed'), $restored->getPassword());
        self::assertNull($restored->locale);
        self::assertStringNotContainsString('hashed', serialize($user));
    }

    public function testReadsSessionsFromBeforeWithOutdatedProperties(): void
    {
        // A session written when locale was still a string, which can't be assigned to the enum now
        $old = 'O:15:"App\\Entity\\User":4:{s:2:"id";N;s:8:"username";s:4:"anna";s:8:"password";s:6:"hashed";s:6:"locale";s:2:"nl";}';

        $restored = unserialize($old);

        self::assertSame('anna', $restored->getUserIdentifier());
        self::assertSame('hashed', $restored->getPassword());
        self::assertNull($restored->locale);
    }

    public function testEndingTheMembershipMakesItAGuestAccount(): void
    {
        $user = new User();
        $user->enabled = true;
        $user->setRoles(['ROLE_ADMIN']);

        $user->endMembership(new \DateTimeImmutable('2026-12-23 10:00'));

        self::assertTrue($user->enabled);
        self::assertTrue($user->isFormerMember());
        self::assertEquals(new \DateTimeImmutable('2026-12-23 10:00'), $user->membershipEndedAt);
        self::assertSame(['ROLE_USER', 'ROLE_GUEST'], $user->getRoles());

        $user->activate(\App\Entity\ActivationMethod::Committee);
        self::assertFalse($user->guest);
        self::assertNull($user->membershipEndedAt);
        self::assertSame(['ROLE_ADMIN', 'ROLE_USER', 'ROLE_MEMBER'], $user->getRoles());
    }

    public function testAGuestWhoJoinedForAnEventIsNoFormerMember(): void
    {
        $user = new User();
        $user->guest = true;

        self::assertFalse($user->isFormerMember());
        self::assertSame(['ROLE_USER', 'ROLE_GUEST'], $user->getRoles());
    }
}
