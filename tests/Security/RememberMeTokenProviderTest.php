<?php

namespace App\Tests\Security;

use App\Entity\Security\RememberMeToken;
use App\Entity\User;
use App\Repository\Security\RememberMeTokenRepository;
use App\Repository\UserRepository;
use App\Security\RememberedDevices;
use App\Security\RememberMeTokenProvider;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\RememberMe\PersistentToken;
use Symfony\Component\Security\Core\Exception\TokenNotFoundException;

class RememberMeTokenProviderTest extends TestCase
{
    private const string SERIES = 'AbCdEfGhIjKlMnOpQrStUvWxYz0123456789-_AbCdEf';

    private Session $session;
    private ?RememberMeToken $stored = null;
    /** @var list<object> */
    private array $persisted = [];

    private function user(): User
    {
        $user = new User();
        $user->username = 'member';

        return $user;
    }

    private function provider(): RememberMeTokenProvider
    {
        $tokens = $this->createStub(RememberMeTokenRepository::class);
        $tokens->method('find')->willReturnCallback(fn(string $series) => $this->stored?->series === $series ? $this->stored : null);
        $users = $this->createStub(UserRepository::class);
        $users->method('findOneBy')->willReturnCallback(fn(array $criteria) => $criteria === ['username' => 'member'] ? $this->user() : null);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('persist')->willReturnCallback(function (object $entity) { $this->persisted[] = $entity; });

        $request = Request::create('/login', 'POST', server: ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 14) Chrome/131.0 Mobile Safari/537.36']);
        $this->session = new Session(new MockArraySessionStorage());
        $request->setSession($this->session);
        $stack = new RequestStack();
        $stack->push($request);

        return new RememberMeTokenProvider($tokens, $users, $em, $stack);
    }

    private function store(string $value, string $lastUsed = 'now'): void
    {
        $this->stored = new RememberMeToken(self::SERIES, $this->user(), RememberMeToken::hash($value), 'digest', new DateTimeImmutable($lastUsed));
    }

    public function testNewTokenStoresTheHashDigestAndDevice(): void
    {
        $this->provider()->createNewToken(new PersistentToken('member', self::SERIES, 'secret.digest', new DateTimeImmutable()));

        [$token] = $this->persisted;
        self::assertInstanceOf(RememberMeToken::class, $token);
        self::assertSame(RememberMeToken::hash('secret'), $token->tokenHash);
        self::assertSame('digest', $token->digest);
        self::assertStringContainsString('Android', $token->userAgent);
        self::assertSame(self::SERIES, $this->session->get(RememberedDevices::SESSION_KEY));
    }

    public function testNewTokenForAnUnknownUserIsRefused(): void
    {
        $this->expectException(TokenNotFoundException::class);
        $this->provider()->createNewToken(new PersistentToken('nobody', self::SERIES, 'secret', new DateTimeImmutable()));
    }

    public function testLoadedTokenCarriesTheHashAndDigestForTheHandler(): void
    {
        $this->store('secret');

        $token = $this->provider()->loadTokenBySeries(self::SERIES);

        self::assertSame('member', $token->getUserIdentifier());
        self::assertSame(RememberMeToken::hash('secret') . '.digest', $token->getTokenValue());
    }

    public function testSeriesInAnotherCaseIsNotFound(): void
    {
        $this->store('secret');

        $this->expectException(TokenNotFoundException::class);
        $this->provider()->loadTokenBySeries(strtolower(self::SERIES));
    }

    public function testExpiredTokenIsNotFound(): void
    {
        $this->store('secret', '-1 year -1 minute');

        $this->expectException(TokenNotFoundException::class);
        $this->provider()->loadTokenBySeries(self::SERIES);
    }

    public function testVerifyingTellsTheSessionItsDevice(): void
    {
        $this->store('secret');
        $provider = $this->provider();
        $token = $provider->loadTokenBySeries(self::SERIES);

        self::assertFalse($provider->verifyToken($token, 'wrong.digest'));
        self::assertNull($this->session->get(RememberedDevices::SESSION_KEY));
        self::assertTrue($provider->verifyToken($token, 'secret.digest'));
        self::assertSame(self::SERIES, $this->session->get(RememberedDevices::SESSION_KEY));
    }

    public function testVerifyingADeletedTokenFails(): void
    {
        $provider = $this->provider();

        self::assertFalse($provider->verifyToken(new PersistentToken('member', self::SERIES, 'x', new DateTimeImmutable()), 'secret'));
    }
}
