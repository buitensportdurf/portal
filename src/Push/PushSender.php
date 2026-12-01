<?php

namespace App\Push;

use App\Entity\Event\Event;
use App\Entity\PushNotification;
use App\Entity\Security\PushSubscription;
use App\Entity\User;
use App\Repository\Security\PushSubscriptionRepository;
use App\Service\LocalDate;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpClient\HttplugClient;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

/**
 * Sends push notifications to the devices of members who turned them on, next to the emails.
 *
 * Does nothing until the VAPID keys are set (VAPID_PUBLIC_KEY, VAPID_PRIVATE_KEY): then the site
 * doesn't offer push either. A failing push service is logged, never an error for the sender.
 */
class PushSender
{
    private ?WebPush $webPush = null;

    public function __construct(
        private readonly PushSubscriptionRepository $subscriptions,
        private readonly UrlGeneratorInterface      $urls,
        private readonly TranslatorInterface        $translator,
        private readonly LoggerInterface            $logger,
        #[Autowire(env: 'VAPID_PUBLIC_KEY')]
        public readonly string                      $publicKey,
        #[Autowire(env: 'VAPID_PRIVATE_KEY')]
        private readonly string                     $privateKey,
        #[Autowire(env: 'VAPID_SUBJECT')]
        private readonly string                     $subject,
        #[Autowire(param: 'kernel.default_locale')]
        private readonly string                     $defaultLocale,
    ) {}

    public function isEnabled(): bool
    {
        return $this->publicKey !== '' && $this->privateKey !== '';
    }

    public function remind(User $user, Event $event): void
    {
        $locale = $this->locale($user);
        $this->send($user, PushNotification::Reminder, new PushMessage(
            t('Reminder: {event}', ['event' => $event->name])->trans($this->translator, $locale),
            $this->when($event, $locale),
            $this->link($event),
            'reminder-' . $event->id,
        ));
    }

    public function eventChanged(User $user, Event $event, bool $cancelled): void
    {
        $locale = $this->locale($user);
        $title = $cancelled
            ? t('Event cancelled: {event}', ['event' => $event->name])
            : t('Event changed: {event}', ['event' => $event->name]);
        $this->send($user, PushNotification::EventChanged, new PushMessage(
            $title->trans($this->translator, $locale),
            $this->when($event, $locale),
            $this->link($event),
            'event-' . $event->id,
        ));
    }

    /**
     * To every device of the member, if they want this kind of notification.
     */
    public function send(User $user, PushNotification $notification, PushMessage $message): void
    {
        if (!$this->isEnabled() || !$user->wantsPush($notification)) {
            return;
        }
        $this->deliver($this->subscriptions->forUser($user), $message);
    }

    /**
     * @param list<PushSubscription> $subscriptions
     */
    public function deliver(array $subscriptions, PushMessage $message): void
    {
        if (!$this->isEnabled() || $subscriptions === []) {
            return;
        }
        $payload = json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        try {
            $webPush = $this->webPush();
            foreach ($subscriptions as $subscription) {
                $webPush->queueNotification(
                    new Subscription($subscription->endpoint, $subscription->publicKey, $subscription->authToken, $subscription->contentEncoding),
                    $payload,
                    // Worth a day: a reminder or change that arrives later is old news
                    ['TTL' => 86400, 'urgency' => 'normal', 'topic' => substr(hash('sha256', $message->tag), 0, 32)],
                );
            }
            $gone = [];
            foreach ($webPush->flush() as $report) {
                if ($report->isSubscriptionExpired()) {
                    $gone[] = $report->getEndpoint();
                } elseif (!$report->isSuccess()) {
                    $this->logger->warning('Push notification not delivered', ['reason' => $report->getReason()]);
                }
            }
            $this->subscriptions->deleteEndpoints($gone);
        } catch (\Throwable $e) {
            $this->logger->error('Could not send push notifications', ['exception' => $e]);
        }
    }

    private function webPush(): WebPush
    {
        if ($this->webPush === null) {
            $client = new HttplugClient();
            $this->webPush = new WebPush(
                ['VAPID' => ['subject' => $this->subject, 'publicKey' => $this->publicKey, 'privateKey' => $this->privateKey]],
                client: $client,
                asyncClient: $client,
                logger: $this->logger,
            );
            $this->webPush->setReuseVAPIDHeaders(true);
        }

        return $this->webPush;
    }

    private function locale(User $user): string
    {
        return $user->locale?->value ?? $this->defaultLocale;
    }

    private function when(Event $event, string $locale): string
    {
        $date = $event->startDate === null ? '' : LocalDate::format($event->startDate, LocalDate::LONG_DAY_MONTH_TIME, $locale);

        return implode(' · ', array_filter([$date, $event->location]));
    }

    private function link(Event $event): string
    {
        return $this->urls->generate('event_event_show', $event->routeParameters(), UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
