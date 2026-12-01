<?php

namespace App\Tests\Recurrence;

use App\Entity\EmailNotification;
use App\Entity\Event\Event;
use App\Entity\Event\EventSubscription;
use App\Entity\PushNotification;
use App\Entity\User;
use App\Push\PushSender;
use App\Recurrence\Plan\ChangeType;
use App\Recurrence\Plan\OccurrenceChange;
use App\Recurrence\SubscriberNotifier;
use App\Service\EmailFactory;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class SubscriberNotifierTest extends TestCase
{
    private function member(string $username, bool $email, bool $push): User
    {
        $user = new User();
        $user->username = $username;
        $user->name = $username;
        $user->email = $username . '@example.invalid';
        $user->emailNotifications = $email ? EmailNotification::cases() : [];
        $user->pushNotifications = $push ? PushNotification::cases() : [];

        return $user;
    }

    private function cancellation(User ...$members): OccurrenceChange
    {
        $event = new Event();
        $event->name = 'Training';
        $event->startDate = new DateTimeImmutable('+1 week');
        foreach ($members as $member) {
            $subscription = new EventSubscription();
            $subscription->createdUser = $member;
            $event->addEventSubscription($subscription);
        }

        return new OccurrenceChange(ChangeType::Cancel, $event, $event->startDate);
    }

    /**
     * @return array{list<string>, list<string>} who got an email, who got a push notification
     */
    private function notify(OccurrenceChange $change): array
    {
        $emailed = [];
        $pushed = [];
        $factory = $this->createStub(EmailFactory::class);
        $factory->method('eventCancelled')->willReturnCallback(fn(User $user) => new Email()->to($user->email));
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(function (Email $email) use (&$emailed) { $emailed[] = $email->getTo()[0]->getAddress(); });
        $push = $this->createStub(PushSender::class);
        $push->method('eventChanged')->willReturnCallback(function (User $user, Event $event, bool $cancelled) use (&$pushed) {
            // PushSender itself checks whether the member wants it
            if ($cancelled && $user->wantsPush(PushNotification::EventChanged)) {
                $pushed[] = $user->username;
            }
        });

        new SubscriberNotifier($mailer, $factory, new NullLogger(), $push)->notify($change);

        return [$emailed, $pushed];
    }

    public function testEachMemberHearsTheWayTheyWant(): void
    {
        [$emailed, $pushed] = $this->notify($this->cancellation(
            $this->member('mail', email: true, push: false),
            $this->member('push', email: false, push: true),
            $this->member('both', email: true, push: true),
            $this->member('none', email: false, push: false),
        ));

        self::assertSame(['mail@example.invalid', 'both@example.invalid'], $emailed);
        self::assertSame(['push', 'both'], $pushed);
    }

    public function testMembersWhoOnlyWantPushCountAsRecipients(): void
    {
        $change = $this->cancellation($this->member('push', email: false, push: true), $this->member('none', email: false, push: false));

        self::assertCount(1, $change->recipients());
        self::assertTrue($change->notifiesSubscribers());
    }
}
