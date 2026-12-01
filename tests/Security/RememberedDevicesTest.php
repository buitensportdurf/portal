<?php

namespace App\Tests\Security;

use App\Entity\User;
use App\Repository\Security\PushSubscriptionRepository;
use App\Repository\Security\RememberMeTokenRepository;
use App\Security\RememberedDevices;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Http\RememberMe\RememberMeDetails;
use Symfony\Component\Security\Http\RememberMe\RememberMeHandlerInterface;

class RememberedDevicesTest extends TestCase
{
    private function stack(Session $session): RequestStack
    {
        $request = Request::create('/user/profile');
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);

        return $stack;
    }

    public function testPasswordChangeKeepsThisDeviceAndItsNotifications(): void
    {
        $user = new User();
        $session = new Session(new MockArraySessionStorage());
        $session->set(RememberedDevices::SESSION_KEY, 'old-series');
        $rememberMe = $this->createStub(RememberMeHandlerInterface::class);
        // As the token provider does when the new cookie is made
        $rememberMe->method('createRememberMeCookie')->willReturnCallback(fn() => $session->set(RememberedDevices::SESSION_KEY, 'new-series'));
        $tokens = $this->createMock(RememberMeTokenRepository::class);
        $tokens->expects(self::once())->method('deleteForUser')->with($user, 'new-series');
        $push = $this->createMock(PushSubscriptionRepository::class);
        $push->expects(self::once())->method('moveDevice')->with('old-series', 'new-series');

        new RememberedDevices($tokens, $push, $this->stack($session), $rememberMe)->keepOnlyThisDevice($user);
    }

    public function testCurrentSeriesComesFromTheCookie(): void
    {
        $devices = new RememberedDevices(
            $this->createStub(RememberMeTokenRepository::class),
            $this->createStub(PushSubscriptionRepository::class),
            new RequestStack(),
            $this->createStub(RememberMeHandlerInterface::class),
        );
        $request = Request::create('/');
        self::assertNull($devices->currentSeries($request));

        $request->cookies->set(RememberedDevices::COOKIE, new RememberMeDetails('member', time() + 60, 'the-series:the-token')->toString());
        self::assertSame('the-series', $devices->currentSeries($request));

        $request->cookies->set(RememberedDevices::COOKIE, 'nonsense');
        self::assertNull($devices->currentSeries($request));
    }
}
