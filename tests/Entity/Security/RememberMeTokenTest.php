<?php

namespace App\Tests\Entity\Security;

use App\Entity\Security\RememberMeToken;
use App\Entity\User;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class RememberMeTokenTest extends TestCase
{
    private function token(string $value = 'current', ?string $previous = null, ?string $rotatedAt = null): RememberMeToken
    {
        return new RememberMeToken(
            'series',
            new User(),
            RememberMeToken::hash($value),
            'digest',
            new DateTimeImmutable('2026-12-01 12:00'),
            previousTokenHash: $previous === null ? null : RememberMeToken::hash($previous),
            rotatedAt: $rotatedAt === null ? null : new DateTimeImmutable($rotatedAt),
        );
    }

    public function testOnlyTheHashIsStored(): void
    {
        $token = $this->token('secret');

        self::assertNotSame('secret', $token->tokenHash);
        self::assertSame(64, strlen($token->tokenHash));
    }

    public function testSplitValueTakesTheDigestApart(): void
    {
        self::assertSame(['abc', 'def.ghi'], RememberMeToken::splitValue('abc.def.ghi'));
        self::assertSame(['abc', null], RememberMeToken::splitValue('abc'));
    }

    public function testCurrentTokenMatchesWithOrWithoutDigest(): void
    {
        $now = new DateTimeImmutable('2026-12-01 12:00');

        self::assertTrue($this->token()->matches('current', $now));
        self::assertTrue($this->token()->matches('current.digest', $now));
        self::assertFalse($this->token()->matches('other', $now));
    }

    public function testPreviousTokenWorksForAMinuteAfterTheChange(): void
    {
        $token = $this->token('new', previous: 'old', rotatedAt: '2026-12-01 12:00:00');

        self::assertTrue($token->matches('old', new DateTimeImmutable('2026-12-01 12:01:00')));
        self::assertFalse($token->matches('old', new DateTimeImmutable('2026-12-01 12:01:01')));
        self::assertTrue($token->matches('new', new DateTimeImmutable('2026-12-02')));
    }

    public function testExpiresAYearAfterItWasLastUsed(): void
    {
        $token = $this->token();

        self::assertFalse($token->isExpired(new DateTimeImmutable('2027-12-01 12:00')));
        self::assertTrue($token->isExpired(new DateTimeImmutable('2027-12-01 12:00:01')));
    }

    public function testLongUserAgentIsCut(): void
    {
        $token = new RememberMeToken('series', new User(), 'hash', null, new DateTimeImmutable(), str_repeat('x', 300));

        self::assertSame(255, strlen($token->userAgent));
    }
}
