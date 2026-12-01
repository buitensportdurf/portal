<?php

namespace App\Controller;

use App\Entity\PushNotification;
use App\Entity\Security\PushSubscription;
use App\Entity\User;
use App\Push\PushSender;
use App\Repository\Security\PushSubscriptionRepository;
use App\Repository\Security\RememberMeTokenRepository;
use App\Security\RememberedDevices;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Where a browser registers for push notifications (assets/js/push.js), and stops again.
 */
#[Route('/user/push', name: 'user_push')]
#[IsGranted('ROLE_USER')]
class PushController extends AbstractController
{
    public function __construct(
        private readonly PushSubscriptionRepository $subscriptions,
        private readonly RememberMeTokenRepository  $tokens,
        private readonly RememberedDevices          $devices,
        private readonly EntityManagerInterface     $em,
        private readonly PushSender                 $sender,
    ) {}

    /**
     * Turns push on for this device. The first device also turns on every kind of notification
     * for the account: saying yes to "notifications?" should mean something.
     */
    #[Route('/subscribe', name: '_subscribe', methods: ['POST'])]
    #[IsCsrfTokenValid('push', tokenKey: 'X-CSRF-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function subscribe(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();
        $endpoint = $data['endpoint'] ?? null;
        $publicKey = $data['keys']['p256dh'] ?? null;
        $authToken = $data['keys']['auth'] ?? null;
        if (!$this->sender->isEnabled() || !is_string($endpoint) || !PushSubscription::isPushService($endpoint) || !is_string($publicKey) || !is_string($authToken)) {
            return new JsonResponse(['error' => 'Invalid subscription'], Response::HTTP_BAD_REQUEST);
        }
        $encoding = in_array($data['contentEncoding'] ?? null, ['aes128gcm', 'aesgcm'], true) ? $data['contentEncoding'] : 'aes128gcm';
        $series = $this->devices->currentSeries($request);
        $device = $series === null ? null : $this->tokens->find($series);
        $userAgent = $request->headers->get('User-Agent');

        $subscription = $this->subscriptions->findByEndpoint($endpoint);
        if ($subscription === null) {
            $this->em->persist(new PushSubscription($user, $endpoint, $publicKey, $authToken, $encoding, $device, $userAgent));
        } else {
            $subscription->renew($user, $publicKey, $authToken, $encoding, $device, $userAgent);
        }
        if ($user->pushNotifications === []) {
            $user->pushNotifications = PushNotification::cases();
        }
        $this->em->flush();

        return new JsonResponse(['subscribed' => true]);
    }

    #[Route('/unsubscribe', name: '_unsubscribe', methods: ['POST'])]
    #[IsCsrfTokenValid('push', tokenKey: 'X-CSRF-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function unsubscribe(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $endpoint = $request->toArray()['endpoint'] ?? null;
        if (is_string($endpoint)) {
            $this->subscriptions->deleteForUser($user, $endpoint);
        }

        return new JsonResponse(['subscribed' => false]);
    }

    /**
     * Whether this browser's subscription belongs to the logged-in member, so the page can show
     * the right switch (another member may have turned push on in this browser).
     */
    #[Route('/status', name: '_status', methods: ['POST'])]
    #[IsCsrfTokenValid('push', tokenKey: 'X-CSRF-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function status(Request $request): Response
    {
        $endpoint = $request->toArray()['endpoint'] ?? null;
        $subscription = is_string($endpoint) ? $this->subscriptions->findByEndpoint($endpoint) : null;

        return new JsonResponse(['subscribed' => $subscription !== null && $subscription->user === $this->getUser()]);
    }
}
