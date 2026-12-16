<?php

namespace App\Tests\EventListener;

use App\Entity\User;
use App\EventListener\LastActiveListener;
use App\Repository\UserRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

class LastActiveListenerTest extends TestCase
{
    /** @var list<string> */
    private array $marked = [];

    private function handle(?User $user, bool $session = true, bool $impersonated = false): void
    {
        $users = $this->createStub(UserRepository::class);
        $users->method('markActive')->willReturnCallback(function (User $user, DateTimeImmutable $day) {
            $this->marked[] = $day->format('Y-m-d');
        });
        $storage = new TokenStorage();
        if ($user !== null) {
            $token = new UsernamePasswordToken($user, 'main');
            $storage->setToken($impersonated ? new SwitchUserToken($user, 'main', [], new UsernamePasswordToken(self::user(), 'main')) : $token);
        }
        $request = Request::create('/event/index');
        $request->setSession($stored = new Session(new MockArraySessionStorage()));
        if ($session) {
            $request->cookies->set($stored->getName(), 'id');
        }

        new LastActiveListener($storage, $users, new MockClock('2026-12-16 12:00', date_default_timezone_get()))(
            new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST),
        );
    }

    private static function user(?string $lastActive = null): User
    {
        $user = new User();
        $user->username = 'lotte';
        $user->lastActiveOn = $lastActive === null ? null : new DateTimeImmutable($lastActive);

        return $user;
    }

    public function testKeepsTheDayOfAVisit(): void
    {
        $this->handle(self::user());
        $this->handle(self::user('2026-12-15'));

        self::assertSame(['2026-12-16', '2026-12-16'], $this->marked);
    }

    public function testWritesOnlyOnceADay(): void
    {
        $this->handle(self::user('2026-12-16'));

        self::assertSame([], $this->marked);
    }

    public function testAnAdminImpersonatingSomeoneDoesNotCount(): void
    {
        $this->handle(self::user(), impersonated: true);

        self::assertSame([], $this->marked);
    }

    public function testVisitorsAreLeftAlone(): void
    {
        $this->handle(null);
        $this->handle(self::user(), session: false);

        self::assertSame([], $this->marked);
    }
}
