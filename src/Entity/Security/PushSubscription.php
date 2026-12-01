<?php

namespace App\Entity\Security;

use App\Entity\User;
use App\Repository\Security\PushSubscriptionRepository;
use App\Security\DeviceName;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * A browser or installed app that receives push notifications for a member.
 *
 * Tied to the device's login where there is one, so logging the device out (a lost phone) also
 * stops its notifications.
 */
#[ORM\Entity(repositoryClass: PushSubscriptionRepository::class)]
class PushSubscription
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    /**
     * The endpoint is a long URL; its hash keeps it unique.
     */
    #[ORM\Column(length: 64, unique: true)]
    public private(set) string $endpointHash;

    #[ORM\Column(type: 'datetime_immutable')]
    public private(set) DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) User $user,
        #[ORM\Column(type: 'text')]
        public private(set) string $endpoint,
        #[ORM\Column(length: 255)]
        public private(set) string $publicKey,
        #[ORM\Column(length: 255)]
        public private(set) string $authToken,
        #[ORM\Column(length: 20)]
        public private(set) string $contentEncoding = 'aes128gcm',
        #[ORM\ManyToOne, ORM\JoinColumn(name: 'device_series', referencedColumnName: 'series', nullable: true, onDelete: 'CASCADE')]
        public private(set) ?RememberMeToken $device = null,
        #[ORM\Column(length: 255, nullable: true)]
        public private(set) ?string $userAgent = null,
    ) {
        $this->endpointHash = self::hash($endpoint);
        $this->userAgent = $userAgent === null ? null : mb_substr($userAgent, 0, 255);
        $this->createdAt = new DateTimeImmutable();
    }

    /**
     * The push services of Chrome and Android, Safari, Firefox and Edge. The server sends requests
     * to the endpoint a browser gives, so only these hosts: anything else could point at the
     * server's own network.
     */
    private const array PUSH_SERVICES = ['fcm.googleapis.com', 'push.apple.com', 'push.services.mozilla.com', 'notify.windows.com'];

    public static function isPushService(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        if (($parts['scheme'] ?? null) !== 'https' || !isset($parts['host']) || isset($parts['user']) || isset($parts['port'])) {
            return false;
        }
        $host = strtolower($parts['host']);
        foreach (self::PUSH_SERVICES as $service) {
            if ($host === $service || str_ends_with($host, '.' . $service)) {
                return true;
            }
        }

        return false;
    }

    public static function hash(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    /**
     * The same browser subscribing again, possibly for someone else who logged in on it.
     */
    public function renew(User $user, string $publicKey, string $authToken, string $contentEncoding, ?RememberMeToken $device, ?string $userAgent): void
    {
        $this->user = $user;
        $this->publicKey = $publicKey;
        $this->authToken = $authToken;
        $this->contentEncoding = $contentEncoding;
        $this->device = $device;
        $this->userAgent = $userAgent === null ? null : mb_substr($userAgent, 0, 255);
    }

    public function moveTo(RememberMeToken $device): void
    {
        $this->device = $device;
    }

    public function deviceName(): TranslatableMessage
    {
        return DeviceName::fromUserAgent($this->userAgent);
    }
}
