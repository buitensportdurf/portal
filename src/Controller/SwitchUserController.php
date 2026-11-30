<?php

namespace App\Controller;

use LogicException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The firewall switches the user on a POST to this route (switch_user.path in security.yaml) and
 * redirects before any controller runs. A POST carries a CSRF token, so another site cannot make
 * an admin switch.
 */
class SwitchUserController
{
    #[Route('/user/switch', name: 'user_switch', methods: ['POST'])]
    public function __invoke(): never
    {
        throw new LogicException('Handled by the switch_user listener of the firewall');
    }
}
