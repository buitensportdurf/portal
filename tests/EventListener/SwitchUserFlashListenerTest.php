<?php

namespace App\Tests\EventListener;

use App\Entity\User;
use App\EventListener\SwitchUserFlashListener;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Http\Event\SwitchUserEvent;
use Symfony\Contracts\Translation\TranslatableInterface;

class SwitchUserFlashListenerTest extends TestCase
{
    private function switchTo(string $parameter): Session
    {
        $session = new Session(new MockArraySessionStorage());
        $request = Request::create('/user/switch', 'POST', ['_switch_user' => $parameter]);
        $request->setSession($session);
        $user = new User();
        $user->name = 'Test Member';

        new SwitchUserFlashListener()(new SwitchUserEvent($request, $user));

        return $session;
    }

    public function testSwitchingTellsWhoYouActAs(): void
    {
        $flashes = $this->switchTo('testmember')->getFlashBag()->get('success');

        self::assertCount(1, $flashes);
        self::assertInstanceOf(TranslatableInterface::class, $flashes[0]);
        self::assertSame('Now impersonating {name}', $flashes[0]->getMessage());
        self::assertSame(['name' => 'Test Member'], $flashes[0]->getParameters());
    }

    public function testExitingAddsNothing(): void
    {
        self::assertSame([], $this->switchTo('_exit')->getFlashBag()->all());
    }
}
