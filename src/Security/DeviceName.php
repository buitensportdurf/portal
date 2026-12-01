<?php

namespace App\Security;

use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Translation\t;

/**
 * A rough name for a device from its user agent, such as "Chrome on Android", for the list of
 * devices a member is logged in on. Recognising the common browsers and systems is enough.
 */
final class DeviceName
{
    /** Order matters: Edge and Opera also say Chrome, Chrome also says Safari, Android also says Linux */
    private const array BROWSERS = [
        'Edg' => 'Edge',
        'OPR' => 'Opera',
        'SamsungBrowser' => 'Samsung Internet',
        'Firefox' => 'Firefox',
        'FxiOS' => 'Firefox',
        'CriOS' => 'Chrome',
        'Chrome' => 'Chrome',
        'Safari' => 'Safari',
    ];
    private const array SYSTEMS = [
        'iPhone' => 'iPhone',
        'iPad' => 'iPad',
        'Android' => 'Android',
        'Windows' => 'Windows',
        'Mac OS X' => 'Mac',
        'CrOS' => 'ChromeOS',
        'Linux' => 'Linux',
    ];

    /**
     * Render it with |trans.
     */
    public static function fromUserAgent(?string $userAgent): TranslatableMessage
    {
        $browser = self::find(self::BROWSERS, (string) $userAgent);
        $system = self::find(self::SYSTEMS, (string) $userAgent);

        return match (true) {
            $browser !== null && $system !== null => t('{browser} on {system}', ['browser' => $browser, 'system' => $system]),
            $browser !== null || $system !== null => new TranslatableMessage($browser ?? $system),
            default => t('Unknown device'),
        };
    }

    private static function find(array $names, string $userAgent): ?string
    {
        foreach ($names as $needle => $name) {
            if (preg_match('/\b' . preg_quote($needle, '/') . '\b/', $userAgent)) {
                return $name;
            }
        }

        return null;
    }
}
