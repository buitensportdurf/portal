<?php

namespace App\Entity\Security;

use App\Entity\User;
use App\Repository\Security\RememberMeTokenRepository;
use App\Security\DeviceName;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * A device a member stays logged in on: the remember-me cookie of one browser or installed app.
 *
 * Only a hash of the cookie's token is stored, so a copy of the database logs no one in. The token
 * changes every time the cookie logs the member in again; the previous one stays valid for a minute,
 * for requests the browser already sent with the old cookie.
 */
#[ORM\Entity(repositoryClass: RememberMeTokenRepository::class)]
#[ORM\Index(fields: ['lastUsed'])]
class RememberMeToken
{
    /**
     * How long a device stays logged in after the cookie last logged it in.
     */
    public const int LIFETIME = 31_536_000; // a year
    /**
     * How long the token from before the last change still works.
     */
    public const int PREVIOUS_TOKEN_GRACE = 60;

    public function __construct(
        #[ORM\Id, ORM\Column(length: 88, options: ['collation' => 'ascii_bin'])]
        public private(set) string $series,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) User $user,
        #[ORM\Column(length: 64)]
        public private(set) string $tokenHash,
        /**
         * The hash of the account's password from the cookie, which stops it working once the password
         * changes.
         */
        #[ORM\Column(length: 255, nullable: true)]
        public private(set) ?string $digest,
        #[ORM\Column(type: 'datetime_immutable')]
        public private(set) DateTimeImmutable $lastUsed,
        #[ORM\Column(length: 255, nullable: true)]
        public private(set) ?string $userAgent = null,
        #[ORM\Column(type: 'datetime_immutable')]
        public private(set) DateTimeImmutable $createdAt = new DateTimeImmutable(),
        #[ORM\Column(length: 64, nullable: true)]
        public private(set) ?string $previousTokenHash = null,
        #[ORM\Column(type: 'datetime_immutable', nullable: true)]
        public private(set) ?DateTimeImmutable $rotatedAt = null,
    ) {
        $this->userAgent = $userAgent === null ? null : mb_substr($userAgent, 0, 255);
    }

    public static function hash(string $tokenValue): string
    {
        return hash('sha256', $tokenValue);
    }

    /**
     * The cookie's token without the digest, which is stored apart.
     */
    public static function splitValue(string $tokenValue): array
    {
        $parts = explode('.', $tokenValue, 2);

        return [$parts[0], $parts[1] ?? null];
    }

    public function matches(string $tokenValue, DateTimeImmutable $now): bool
    {
        [$token] = self::splitValue($tokenValue);
        if (hash_equals($this->tokenHash, self::hash($token))) {
            return true;
        }

        return $this->previousTokenHash !== null
            && $this->rotatedAt !== null
            && $this->rotatedAt->getTimestamp() + self::PREVIOUS_TOKEN_GRACE >= $now->getTimestamp()
            && hash_equals($this->previousTokenHash, self::hash($token));
    }

    public function isExpired(DateTimeImmutable $now): bool
    {
        return $this->lastUsed->getTimestamp() + self::LIFETIME < $now->getTimestamp();
    }

    public function deviceName(): TranslatableMessage
    {
        return DeviceName::fromUserAgent($this->userAgent);
    }
}
