<?php

namespace App\Tests\Push;

use App\Entity\Event\Event;
use App\Entity\Language;
use App\Entity\PushNotification;
use App\Entity\Security\PushSubscription;
use App\Entity\User;
use App\Push\PushMessage;
use App\Push\PushSender;
use App\Repository\Security\PushSubscriptionRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\IdentityTranslator;

class PushSenderTest extends TestCase
{
    /** @var list<PushSender> */
    private array $senders = [];

    /**
     * @return list<array{list<PushSubscription>, PushMessage}>
     */
    private function delivered(): array
    {
        return array_merge(...array_map(fn(PushSender $sender) => $sender->sent, $this->senders));
    }

    private function sender(string $publicKey = 'public', string $privateKey = 'private'): PushSender
    {
        $subscriptions = $this->createStub(PushSubscriptionRepository::class);
        $subscriptions->method('forUser')->willReturnCallback(fn(User $user) => [new PushSubscription($user, 'https://fcm.googleapis.com/fcm/send/x', 'key', 'auth')]);
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('https://portal.example/event/training');

        // Records what would go to the push services instead of sending it
        $sender = new class($subscriptions, $urls, new IdentityTranslator(), new NullLogger(), $publicKey, $privateKey, 'mailto:test@example.invalid', 'nl') extends PushSender {
            /** @var list<array{list<PushSubscription>, PushMessage}> */
            public array $sent = [];

            public function deliver(array $subscriptions, PushMessage $message): void
            {
                if ($this->isEnabled() && $subscriptions !== []) {
                    $this->sent[] = [$subscriptions, $message];
                }
            }
        };
        $this->senders[] = $sender;

        return $sender;
    }

    private function member(PushNotification ...$wanted): User
    {
        $user = new User();
        $user->username = 'member';
        $user->locale = Language::En;
        $user->pushNotifications = $wanted;

        return $user;
    }

    private function event(): Event
    {
        $event = new Event();
        $event->name = 'Training';
        $event->location = 'Hal';
        $event->startDate = new DateTimeImmutable('2026-12-08 19:00');

        return $event;
    }

    public function testWithoutKeysPushIsOff(): void
    {
        self::assertFalse($this->sender(publicKey: '')->isEnabled());
        self::assertFalse($this->sender(privateKey: '')->isEnabled());
        self::assertTrue($this->sender()->isEnabled());

        $this->sender(publicKey: '')->remind($this->member(PushNotification::Reminder), $this->event());
        self::assertSame([], $this->delivered());
    }

    public function testOnlyWhatTheMemberTurnedOn(): void
    {
        $this->sender()->remind($this->member(PushNotification::EventChanged), $this->event());

        self::assertSame([], $this->delivered());
    }

    public function testReminder(): void
    {
        $this->sender()->remind($this->member(PushNotification::Reminder), $this->event());

        [[$subscriptions, $message]] = $this->delivered();
        self::assertCount(1, $subscriptions);
        self::assertStringContainsString('Training', $message->title);
        self::assertStringContainsString('19:00', $message->body);
        self::assertStringEndsWith('· Hal', $message->body);
        self::assertSame('https://portal.example/event/training', $message->url);
    }

    public function testChangeAndCancellationShareATag(): void
    {
        $sender = $this->sender();
        $member = $this->member(PushNotification::EventChanged);
        $event = $this->event();

        $sender->eventChanged($member, $event, false);
        $sender->eventChanged($member, $event, true);

        [[, $changed], [, $cancelled]] = $this->delivered();
        // The cancellation replaces the change notification on the phone
        self::assertSame($changed->tag, $cancelled->tag);
        self::assertNotSame($changed->title, $cancelled->title);
    }

    public function testMessageAsTheServiceWorkerReadsIt(): void
    {
        $message = new PushMessage('Title', 'Body', 'https://portal.example/', 'tag');

        self::assertSame('{"title":"Title","body":"Body","url":"https://portal.example/","tag":"tag"}', json_encode($message, JSON_UNESCAPED_SLASHES));
    }
}
