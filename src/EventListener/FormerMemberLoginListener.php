<?php

namespace App\EventListener;

use App\Entity\User;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Security\Http\Authenticator\RememberMeAuthenticator;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

use function Symfony\Component\Translation\t;

/**
 * Tells a former member, when they log in, why their account now only has guest access.
 * Not on the silent remember-me login, or it would show up again and again.
 */
#[AsEventListener]
class FormerMemberLoginListener
{
    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        $session = $event->getRequest()->hasSession() ? $event->getRequest()->getSession() : null;
        if (!$user instanceof User || !$user->isFormerMember() || $event->getAuthenticator() instanceof RememberMeAuthenticator
            || !$session instanceof FlashBagAwareSessionInterface) {
            return;
        }

        $session->getFlashBag()->add('info', t('Your Durf membership has ended according to the member administration, so your account now works as a guest account: you can still join events that are open to guests. Think this is a mistake? Contact the board.'));
    }
}
