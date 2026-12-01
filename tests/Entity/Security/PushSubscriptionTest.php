<?php

namespace App\Tests\Entity\Security;

use App\Entity\Security\PushSubscription;
use App\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PushSubscriptionTest extends TestCase
{
    public static function endpoints(): iterable
    {
        yield 'Chrome and Android' => ['https://fcm.googleapis.com/fcm/send/abc:def', true];
        yield 'Safari' => ['https://web.push.apple.com/QGuQyavXutnMH', true];
        yield 'Firefox' => ['https://updates.push.services.mozilla.com/wpush/v2/gAAAAA', true];
        yield 'Edge' => ['https://wns2-par02p.notify.windows.com/w/?token=abc', true];
        yield 'no https' => ['http://fcm.googleapis.com/fcm/send/abc', false];
        yield 'own network' => ['https://localhost/admin', false];
        yield 'internal address' => ['https://10.0.0.1/', false];
        yield 'look-alike host' => ['https://fcm.googleapis.com.example.org/x', false];
        yield 'look-alike suffix' => ['https://evilpush.apple.com.attacker.net/x', false];
        yield 'host as a user name' => ['https://fcm.googleapis.com@attacker.net/x', false];
        yield 'other port' => ['https://fcm.googleapis.com:8443/x', false];
        yield 'not a URL' => ['fcm.googleapis.com', false];
    }

    #[DataProvider('endpoints')]
    public function testOnlyKnownPushServices(string $endpoint, bool $allowed): void
    {
        self::assertSame($allowed, PushSubscription::isPushService($endpoint));
    }

    public function testEndpointIsFoundByItsHash(): void
    {
        $subscription = new PushSubscription(new User(), 'https://fcm.googleapis.com/fcm/send/abc', 'key', 'auth');

        self::assertSame(PushSubscription::hash('https://fcm.googleapis.com/fcm/send/abc'), $subscription->endpointHash);
        self::assertSame('aes128gcm', $subscription->contentEncoding);
    }

    public function testSubscribingAgainCanBeForAnotherMember(): void
    {
        $other = new User();
        $subscription = new PushSubscription(new User(), 'https://fcm.googleapis.com/fcm/send/abc', 'key', 'auth');

        $subscription->renew($other, 'new-key', 'new-auth', 'aesgcm', null, str_repeat('x', 300));

        self::assertSame($other, $subscription->user);
        self::assertSame('new-key', $subscription->publicKey);
        self::assertSame('aesgcm', $subscription->contentEncoding);
        self::assertSame(255, strlen($subscription->userAgent));
    }
}
