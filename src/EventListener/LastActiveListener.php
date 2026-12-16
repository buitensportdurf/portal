<?php

namespace App\EventListener;

use App\Entity\User;
use App\Repository\UserRepository;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;

/**
 * Keeps the day an account was last used, written at most once a day. Logins would say little: a
 * device stays logged in for a year. An admin looking around as someone else does not count.
 */
// After LoggedOutDeviceListener (4), which ends the request of a device that was logged out
#[AsEventListener(event: KernelEvents::REQUEST, priority: 2)]
readonly class LastActiveListener
{
    public function __construct(
        private TokenStorageInterface $tokenStorage,
        private UserRepository        $users,
        private ClockInterface        $clock,
    ) {}

    public function __invoke(RequestEvent $event): void
    {
        // Without a session nobody is logged in yet; asking would start one for every visitor
        if (!$event->isMainRequest() || !$event->getRequest()->hasPreviousSession()) {
            return;
        }
        $token = $this->tokenStorage->getToken();
        $user = $token?->getUser();
        if (!$user instanceof User || $token instanceof SwitchUserToken) {
            return;
        }

        $today = $this->clock->now()->setTimezone(new DateTimeZone(date_default_timezone_get()));
        if ($user->lastActiveOn?->format('Y-m-d') !== $today->format('Y-m-d')) {
            $this->users->markActive($user, $today);
        }
    }
}
