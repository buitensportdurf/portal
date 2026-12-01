<?php

namespace App\Security;

use App\Entity\Security\RememberMeToken;
use App\Repository\Security\RememberMeTokenRepository;
use App\Repository\UserRepository;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\RememberMe\PersistentToken;
use Symfony\Component\Security\Core\Authentication\RememberMe\PersistentTokenInterface;
use Symfony\Component\Security\Core\Authentication\RememberMe\TokenProviderInterface;
use Symfony\Component\Security\Core\Authentication\RememberMe\TokenVerifierInterface;
use Symfony\Component\Security\Core\Exception\TokenNotFoundException;

/**
 * Stores remember-me cookies as RememberMeToken rows, one per device, so members can see where they
 * are logged in and log a device out. Symfony's remember-me handler does the rest: it changes the
 * token whenever the cookie logs someone in, and refuses it once the password changed.
 */
readonly class RememberMeTokenProvider implements TokenProviderInterface, TokenVerifierInterface
{
    public function __construct(
        private RememberMeTokenRepository $tokens,
        private UserRepository            $users,
        private EntityManagerInterface    $em,
        private RequestStack              $requestStack,
    ) {}

    public function loadTokenBySeries(string $series): PersistentTokenInterface
    {
        $token = $this->tokens->find($series);
        // The column compares case-sensitively, but a series is never trusted on the database alone
        if ($token === null || $token->series !== $series || $token->isExpired(new DateTimeImmutable())) {
            throw new TokenNotFoundException('No token found.');
        }

        return new PersistentToken(
            $token->user->getUserIdentifier(),
            $token->series,
            // The handler reads the digest from behind the dot; the hash itself never has one
            $token->tokenHash . ($token->digest === null ? '' : '.' . $token->digest),
            $token->lastUsed,
        );
    }

    public function deleteTokenBySeries(string $series): void
    {
        $this->tokens->deleteSeries($series);
    }

    public function updateToken(string $series, #[\SensitiveParameter] string $tokenValue, DateTimeInterface $lastUsed): void
    {
        [$token, $digest] = RememberMeToken::splitValue($tokenValue);
        $this->em->createQueryBuilder()
            ->update(RememberMeToken::class, 't')
            ->set('t.tokenHash', ':hash')
            ->set('t.digest', ':digest')
            ->set('t.lastUsed', ':lastUsed')
            ->where('t.series = :series')
            ->setParameter('hash', RememberMeToken::hash($token))
            ->setParameter('digest', $digest)
            ->setParameter('lastUsed', DateTimeImmutable::createFromInterface($lastUsed), 'datetime_immutable')
            ->setParameter('series', $series)
            ->getQuery()
            ->execute();
    }

    public function createNewToken(PersistentTokenInterface $token): void
    {
        $user = $this->users->findOneBy(['username' => $token->getUserIdentifier()])
            ?? throw new TokenNotFoundException('No user for this token.');
        [$value, $digest] = RememberMeToken::splitValue($token->getTokenValue());

        // Logging in somewhere is as good a moment as any to forget devices nobody used for a year
        $this->tokens->deleteExpired();
        $this->em->persist(new RememberMeToken(
            $token->getSeries(),
            $user,
            RememberMeToken::hash($value),
            $digest,
            DateTimeImmutable::createFromInterface($token->getLastUsed()),
            $this->requestStack->getMainRequest()?->headers->get('User-Agent'),
        ));
        $this->em->flush();
        $this->rememberInSession($token->getSeries());
    }

    public function verifyToken(PersistentTokenInterface $token, #[\SensitiveParameter] string $tokenValue): bool
    {
        $stored = $this->tokens->find($token->getSeries());
        if ($stored === null || !$stored->matches($tokenValue, new DateTimeImmutable())) {
            return false;
        }
        $this->rememberInSession($stored->series);

        return true;
    }

    /**
     * The session knows its device, so logging the device out ends the session too (LoggedOutDeviceListener).
     */
    private function rememberInSession(string $series): void
    {
        $session = $this->requestStack->getMainRequest()?->hasSession() ? $this->requestStack->getSession() : null;
        $session?->set(RememberedDevices::SESSION_KEY, $series);
    }

    /**
     * Keeps the token being replaced valid for a minute, for requests sent with the old cookie.
     */
    public function updateExistingToken(PersistentTokenInterface $token, #[\SensitiveParameter] string $tokenValue, DateTimeInterface $lastUsed): void
    {
        [$currentHash] = RememberMeToken::splitValue($token->getTokenValue());
        $this->em->createQueryBuilder()
            ->update(RememberMeToken::class, 't')
            ->set('t.previousTokenHash', ':hash')
            ->set('t.rotatedAt', ':now')
            ->where('t.series = :series')
            ->setParameter('hash', $currentHash)
            ->setParameter('now', DateTimeImmutable::createFromInterface($lastUsed), 'datetime_immutable')
            ->setParameter('series', $token->getSeries())
            ->getQuery()
            ->execute();
    }
}
