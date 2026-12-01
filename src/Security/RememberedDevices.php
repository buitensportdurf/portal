<?php

namespace App\Security;

use App\Entity\User;
use App\Repository\Security\PushSubscriptionRepository;
use App\Repository\Security\RememberMeTokenRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\RememberMe\RememberMeDetails;
use Symfony\Component\Security\Http\RememberMe\RememberMeHandlerInterface;

/**
 * The devices a member stays logged in on, and the one making the current request.
 */
readonly class RememberedDevices
{
    /** The remember_me cookie name in security.yaml (Symfony's default) */
    public const string COOKIE = 'REMEMBERME';
    /** The series of the device the session belongs to */
    public const string SESSION_KEY = '_remembered_device';

    public function __construct(
        private RememberMeTokenRepository  $tokens,
        private PushSubscriptionRepository $pushSubscriptions,
        private RequestStack               $requestStack,
        #[Autowire(service: 'security.authenticator.remember_me_handler.main')]
        private RememberMeHandlerInterface $rememberMe,
    ) {}

    /**
     * The series of this browser's remember-me cookie, if it has one.
     */
    public function currentSeries(Request $request): ?string
    {
        $cookie = $request->cookies->get(self::COOKIE);
        if (!is_string($cookie)) {
            return null;
        }
        try {
            return explode(':', RememberMeDetails::fromRawCookie($cookie)->getValue(), 2)[0];
        } catch (AuthenticationException) {
            return null;
        }
    }

    /**
     * After a password change: logs every other device out, and gives this one a new cookie, as
     * the old one stops working with the new password. Its push notifications move along.
     */
    public function keepOnlyThisDevice(User $user): void
    {
        $session = $this->requestStack->getSession();
        $before = $session->get(self::SESSION_KEY);
        // Stores the new device in the session (RememberMeTokenProvider)
        $this->rememberMe->createRememberMeCookie($user);
        $after = $session->get(self::SESSION_KEY);

        if (is_string($before) && is_string($after) && $before !== $after) {
            $this->pushSubscriptions->moveDevice($before, $after);
        }
        $this->tokens->deleteForUser($user, is_string($after) ? $after : null);
    }
}
