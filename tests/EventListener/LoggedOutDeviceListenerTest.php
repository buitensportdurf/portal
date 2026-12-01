<?php

namespace App\Tests\EventListener;

use App\Entity\Security\RememberMeToken;
use App\Entity\User;
use App\EventListener\LoggedOutDeviceListener;
use App\Repository\Security\RememberMeTokenRepository;
use App\Security\RememberedDevices;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class LoggedOutDeviceListenerTest extends TestCase
{
    private bool $loggedOut = false;

    private function handle(?string $sessionSeries, bool $tokenExists, bool $loggedIn = true): RequestEvent
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($loggedIn ? new User() : null);
        $security->method('logout')->willReturnCallback(function () { $this->loggedOut = true; return null; });
        $tokens = $this->createStub(RememberMeTokenRepository::class);
        $tokens->method('find')->willReturn($tokenExists ? new RememberMeToken('s', new User(), 'h', null, new DateTimeImmutable()) : null);
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/login');

        $session = new Session(new MockArraySessionStorage());
        if ($sessionSeries !== null) {
            $session->set(RememberedDevices::SESSION_KEY, $sessionSeries);
        }
        $request = Request::create('/event/index');
        $request->setSession($session);
        $request->cookies->set($session->getName(), 'id');
        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);

        new LoggedOutDeviceListener($security, $tokens, $urls)($event);

        return $event;
    }

    public function testSessionOfALoggedOutDeviceEnds(): void
    {
        $event = $this->handle('series', tokenExists: false);

        self::assertTrue($this->loggedOut);
        self::assertSame('/login', $event->getResponse()?->headers->get('Location'));
    }

    public function testSessionOfADeviceThatIsStillLoggedInGoesOn(): void
    {
        $event = $this->handle('series', tokenExists: true);

        self::assertFalse($this->loggedOut);
        self::assertNull($event->getResponse());
    }

    public function testSessionFromBeforeDevicesGoesOn(): void
    {
        self::assertNull($this->handle(null, tokenExists: false)->getResponse());
        self::assertFalse($this->loggedOut);
    }

    public function testVisitorsAreLeftAlone(): void
    {
        self::assertNull($this->handle('series', tokenExists: false, loggedIn: false)->getResponse());
    }
}
