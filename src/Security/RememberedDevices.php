<?php

namespace App\Security;

use App\Entity\User;
use App\Repository\Security\RememberMeTokenRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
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
     * the old one stops working with the new password.
     */
    public function keepOnlyThisDevice(User $user): void
    {
        $this->tokens->deleteForUser($user);
        $this->rememberMe->createRememberMeCookie($user);
    }
}
