<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Security\Http\Event\SwitchUserEvent;
use Symfony\Component\Security\Http\Firewall\SwitchUserListener;

use function Symfony\Component\Translation\t;

/**
 * Tells the admin who they are acting as, now that the firewall does the switching.
 */
#[AsEventListener]
class SwitchUserFlashListener
{
    public function __invoke(SwitchUserEvent $event): void
    {
        $request = $event->getRequest();
        $session = $request->hasSession() ? $request->getSession() : null;
        $exiting = $request->request->get('_switch_user', $request->query->get('_switch_user')) === SwitchUserListener::EXIT_VALUE;
        if ($exiting || !$session instanceof FlashBagAwareSessionInterface) {
            return;
        }

        $session->getFlashBag()->add('success', t('Now impersonating {name}', ['name' => (string) $event->getTargetUser()]));
    }
}
