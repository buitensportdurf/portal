<?php

namespace App\Tests\EventListener;

use App\Entity\User;
use App\EventListener\FormerMemberLoginListener;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Authenticator\RememberMeAuthenticator;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

class FormerMemberLoginListenerTest extends TestCase
{
    private function login(User $user, ?AuthenticatorInterface $authenticator = null): Session
    {
        $session = new Session(new MockArraySessionStorage());
        $request = Request::create('/login', 'POST');
        $request->setSession($session);
        $user->username = 'anna';
        $event = new LoginSuccessEvent(
            $authenticator ?? $this->createStub(AuthenticatorInterface::class),
            new SelfValidatingPassport(new UserBadge('anna', fn() => $user)),
            new UsernamePasswordToken($user, 'main', $user->getRoles()),
            $request,
            null,
            'main',
        );

        new FormerMemberLoginListener()($event);

        return $session;
    }

    public function testTellsAFormerMemberWhyTheyAreAGuest(): void
    {
        $user = new User();
        $user->endMembership();

        self::assertCount(1, $this->login($user)->getFlashBag()->get('info'));
    }

    public function testSaysNothingToMembersAndOtherGuests(): void
    {
        $guest = new User();
        $guest->guest = true;

        self::assertSame([], $this->login(new User())->getFlashBag()->all());
        self::assertSame([], $this->login($guest)->getFlashBag()->all());
    }

    public function testSaysNothingOnTheSilentRememberMeLogin(): void
    {
        $user = new User();
        $user->endMembership();
        $rememberMe = new \ReflectionClass(RememberMeAuthenticator::class)->newInstanceWithoutConstructor();

        self::assertSame([], $this->login($user, $rememberMe)->getFlashBag()->all());
    }
}
