<?php

namespace App\Tests\Entity\Event;

use App\Entity\Event\Event;
use App\Entity\Event\EventSubscription;
use App\Entity\User;
use App\Recurrence\SeriesField;
use DateInterval;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class EventTest extends TestCase
{
    private function createEvent(): Event
    {
        $event = new Event();
        $event->name = 'Test Event';
        $event->location = 'Test Location';
        $event->startDate = new DateTimeImmutable('+1 week');
        $event->endDate = $event->startDate->add(new DateInterval('PT2H'));

        return $event;
    }

    private function createUser(string $name = 'testuser'): User
    {
        $user = new User();
        $user->username = $name;
        $user->name = $name;
        $user->password = 'hashed';

        return $user;
    }

    private function subscribeUser(Event $event, User $user, int $amount = 1): EventSubscription
    {
        $subscription = new EventSubscription();
        $subscription->createdUser = $user;
        $subscription->amount = $amount;
        $subscription->event = $event;

        return $subscription;
    }

    // --- Subscription Open Date ---

    public function testIsPastSubscriptionOpenDateNullMeansOpen(): void
    {
        $event = $this->createEvent();
        self::assertNull($event->subscriptionOpenDate);
        self::assertTrue($event->isPastSubscriptionOpenDate());
    }

    public function testIsPastSubscriptionOpenDateInThePast(): void
    {
        $event = $this->createEvent();
        $event->subscriptionOpenDate = new DateTimeImmutable('-1 day');
        self::assertTrue($event->isPastSubscriptionOpenDate());
    }

    public function testIsPastSubscriptionOpenDateInTheFuture(): void
    {
        $event = $this->createEvent();
        $event->subscriptionOpenDate = new DateTimeImmutable('+1 day');
        self::assertFalse($event->isPastSubscriptionOpenDate());
    }

    public function testIsPastSubscriptionOpenDateWithExplicitDate(): void
    {
        $event = $this->createEvent();
        $event->subscriptionOpenDate = new DateTimeImmutable('2025-06-01');

        $before = new \DateTime('2025-05-31');
        $after = new \DateTime('2025-06-02');

        self::assertFalse($event->isPastSubscriptionOpenDate($before));
        self::assertTrue($event->isPastSubscriptionOpenDate($after));
    }

    // --- Subscription Deadline ---

    public function testIsNotPastSubscriptionDeadlineNullMeansOpen(): void
    {
        $event = $this->createEvent();
        self::assertNull($event->subscriptionDeadline);
        self::assertTrue($event->isNotPastSubscriptionDeadline());
    }

    public function testIsNotPastSubscriptionDeadlineInTheFuture(): void
    {
        $event = $this->createEvent();
        $event->subscriptionDeadline = new DateTimeImmutable('+1 day');
        self::assertTrue($event->isNotPastSubscriptionDeadline());
    }

    public function testIsNotPastSubscriptionDeadlineInThePast(): void
    {
        $event = $this->createEvent();
        $event->subscriptionDeadline = new DateTimeImmutable('-1 day');
        self::assertFalse($event->isNotPastSubscriptionDeadline());
    }

    // --- Open for subscription ---

    public static function closedEvents(): iterable
    {
        yield 'draft' => [fn(Event $event) => $event->published = false];
        yield 'cancelled' => [fn(Event $event) => $event->cancelledAt = new DateTimeImmutable()];
        yield 'not open yet' => [fn(Event $event) => $event->subscriptionOpenDate = new DateTimeImmutable('+1 day')];
        yield 'deadline passed' => [fn(Event $event) => $event->subscriptionDeadline = new DateTimeImmutable('-1 day')];
        yield 'already started' => [fn(Event $event) => $event->startDate = new DateTimeImmutable('-1 day')];
    }

    public function testIsOpenForSubscription(): void
    {
        $event = $this->createEvent();
        $event->published = true;
        self::assertTrue($event->isOpenForSubscription());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('closedEvents')]
    public function testIsNotOpenForSubscription(\Closure $close): void
    {
        $event = $this->createEvent();
        $event->published = true;
        $close($event);
        self::assertFalse($event->isOpenForSubscription());
    }

    // --- Start Date ---

    public function testIsNotPastStartDateFutureEvent(): void
    {
        $event = $this->createEvent();
        self::assertTrue($event->isNotPastStartDate());
    }

    public function testIsNotPastStartDatePastEvent(): void
    {
        $event = $this->createEvent();
        $event->startDate = new DateTimeImmutable('-1 day');
        self::assertFalse($event->isNotPastStartDate());
    }

    // --- Subscriptions ---

    public function testIsSubscribedFalseByDefault(): void
    {
        $event = $this->createEvent();
        $user = $this->createUser();
        self::assertFalse($event->isSubscribed($user));
    }

    public function testIsSubscribedTrueAfterSubscribing(): void
    {
        $event = $this->createEvent();
        $user = $this->createUser();
        $this->subscribeUser($event, $user);

        self::assertTrue($event->isSubscribed($user));
    }

    public function testGetSubscriptionReturnsNullForNonSubscriber(): void
    {
        $event = $this->createEvent();
        $user = $this->createUser();
        self::assertNull($event->getSubscription($user));
    }

    public function testGetSubscriptionReturnsNullForNull(): void
    {
        $event = $this->createEvent();
        self::assertNull($event->getSubscription(null));
    }

    public function testGetSubscriptionReturnsSubscription(): void
    {
        $event = $this->createEvent();
        $user = $this->createUser();
        $subscription = $this->subscribeUser($event, $user);

        self::assertSame($subscription, $event->getSubscription($user));
    }

    public function testAmountOfSubscriptionsEmpty(): void
    {
        $event = $this->createEvent();
        self::assertSame(0, $event->getAmountOfSubscriptions());
    }

    public function testAmountOfSubscriptionsSumsAmounts(): void
    {
        $event = $this->createEvent();
        $this->subscribeUser($event, $this->createUser('user1'), 2);
        $this->subscribeUser($event, $this->createUser('user2'), 3);

        self::assertSame(5, $event->getAmountOfSubscriptions());
    }

    public function testRemoveEventSubscription(): void
    {
        $event = $this->createEvent();
        $user = $this->createUser();
        $subscription = $this->subscribeUser($event, $user);

        $event->removeEventSubscription($subscription);
        self::assertFalse($event->isSubscribed($user));
        self::assertSame(0, $event->getAmountOfSubscriptions());
    }

    // --- Subscriber Limit ---

    public function testSubscriberLimitNullByDefault(): void
    {
        $event = $this->createEvent();
        self::assertNull($event->subscriberLimit);
    }

    public function testSubscriberLimitCanBeSet(): void
    {
        $event = $this->createEvent();
        $event->subscriberLimit = 10;
        self::assertSame(10, $event->subscriberLimit);
    }

    // --- Guests ---

    public function testGuestsNotAllowedByDefault(): void
    {
        $event = $this->createEvent();
        self::assertFalse($event->guestsAllowed);
    }

    public function testGuestsAllowed(): void
    {
        $event = $this->createEvent();
        $event->guestsAllowed = true;
        self::assertTrue($event->guestsAllowed);
    }

    // --- Pricing ---

    public function testMemberPriceDefaultsToZero(): void
    {
        $event = $this->createEvent();
        self::assertSame(0.0, $event->getMemberPrice());
    }

    public function testMemberPriceStoredAsCents(): void
    {
        $event = $this->createEvent();
        $event->setMemberPrice(12.50);
        self::assertSame(12.50, $event->getMemberPrice());
    }

    public function testGuestPriceNullByDefault(): void
    {
        $event = $this->createEvent();
        self::assertNull($event->getGuestPrice());
    }

    // --- Copy From ---

    // --- Tags ---

    public function testTagsEmptyByDefault(): void
    {
        $event = $this->createEvent();
        self::assertCount(0, $event->getTags());
    }

    // --- Recurring Event relationship ---

    public function testRecurringEventNullByDefault(): void
    {
        $event = $this->createEvent();
        self::assertNull($event->recurringEvent);
    }

    // --- Description ---

    public function testDescriptionDefaultsToEmptyString(): void
    {
        $event = $this->createEvent();
        self::assertSame('', $event->description);
    }

    public function testDescriptionCanBeSetToNull(): void
    {
        $event = $this->createEvent();
        $event->description = 'something';
        $event->description = null;
        self::assertSame('', $event->description);
    }

    // --- Published ---

    public function testPublishedTrueByDefault(): void
    {
        $event = new Event();
        self::assertTrue($event->published);
    }

    // --- Subscription unavailable reason ---

    public function testNoReasonWhenSubscribingIsPossible(): void
    {
        $event = $this->createEvent();
        $user = $this->createUser();

        self::assertNull($event->getSubscriptionUnavailableReason($user));
    }

    public function testReasonWhenNotPublished(): void
    {
        $event = $this->createEvent();
        $event->published = false;

        self::assertSame('This event is not published yet.', $event->getSubscriptionUnavailableReason($this->createUser())?->getMessage());
    }

    public function testReasonForGuestWhenGuestsNotAllowed(): void
    {
        $event = $this->createEvent();
        $event->guestsAllowed = false;
        $user = $this->createUser();
        $user->guest = true;

        self::assertSame('This event is for members only.', $event->getSubscriptionUnavailableReason($user)?->getMessage());
    }

    public function testNoMembersOnlyReasonForGuestWhenGuestsAllowed(): void
    {
        $event = $this->createEvent();
        $event->guestsAllowed = true;
        $user = $this->createUser();
        $user->guest = true;

        self::assertNull($event->getSubscriptionUnavailableReason($user));
    }

    public function testReasonWhenEventHasStarted(): void
    {
        $event = $this->createEvent();
        $event->startDate = new DateTimeImmutable('-1 day');

        self::assertSame('This event has already taken place.', $event->getSubscriptionUnavailableReason($this->createUser())?->getMessage());
    }

    public function testReasonWhenDeadlineHasPassed(): void
    {
        $event = $this->createEvent();
        $event->subscriptionDeadline = new DateTimeImmutable('-1 day');

        self::assertSame('The subscription deadline has passed.', $event->getSubscriptionUnavailableReason($this->createUser())?->getMessage());
    }

    public function testReasonWhenAlreadySubscribed(): void
    {
        $event = $this->createEvent();
        $user = $this->createUser();
        $this->subscribeUser($event, $user);

        self::assertSame('You are already subscribed.', $event->getSubscriptionUnavailableReason($user)?->getMessage());
    }

    // --- Series occurrences ---

    public function testNotCancelledByDefault(): void
    {
        self::assertFalse($this->createEvent()->isCancelled());
    }

    public function testReasonWhenCancelled(): void
    {
        $event = $this->createEvent();
        $event->cancelledAt = new DateTimeImmutable();

        self::assertSame('This event has been cancelled.', $event->getSubscriptionUnavailableReason(null)?->getMessage());
    }

    public function testMarkOverriddenKeepsFieldsUnique(): void
    {
        $event = $this->createEvent();
        $event->markOverridden(SeriesField::Location);
        $event->markOverridden(SeriesField::Schedule, SeriesField::Location);

        self::assertSame(['location', 'schedule'], $event->overriddenFields);
        self::assertTrue($event->isOverridden(SeriesField::Schedule));
        self::assertFalse($event->isOverridden(SeriesField::Name));
        self::assertSame([SeriesField::Location, SeriesField::Schedule], $event->getOverriddenFields());
    }

    public function testToStringWithoutNameIsEmpty(): void
    {
        self::assertSame('', (string) new Event());
    }
}
