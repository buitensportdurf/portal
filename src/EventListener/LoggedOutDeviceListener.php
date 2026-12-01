<?php

namespace App\EventListener;

use App\Repository\Security\RememberMeTokenRepository;
use App\Security\RememberedDevices;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Ends the session of a device that was logged out from another one (or by a password change), on
 * its next request, instead of when the session happens to expire.
 */
// After the firewall (priority 8), which loads the user from the session
#[AsEventListener(event: KernelEvents::REQUEST, priority: 4)]
readonly class LoggedOutDeviceListener
{
    public function __construct(
        private Security                  $security,
        private RememberMeTokenRepository $tokens,
        private UrlGeneratorInterface     $urls,
    ) {}

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->hasPreviousSession() || $this->security->getUser() === null) {
            return;
        }
        $series = $request->getSession()->get(RememberedDevices::SESSION_KEY);
        if (!is_string($series) || $this->tokens->find($series) !== null) {
            return;
        }

        $this->security->logout(false);
        $event->setResponse(new RedirectResponse($this->urls->generate('login')));
    }
}
