<?php

namespace App\Entity;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

/**
 * How an account was (last) activated.
 */
enum ActivationMethod: string implements TranslatableInterface
{
    /** By an admin: the button on the user activation page, or the admin */
    case Committee = 'committee';
    /** At registration, because the confirmed address belongs to a member in Conscribo */
    case Conscribo = 'conscribo';
    /** By the nightly membership check (app:members:sync) */
    case Sync = 'sync';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        $message = match ($this) {
            self::Committee => t('By the committee'),
            self::Conscribo => t('At registration, found in Conscribo'),
            self::Sync => t('By the nightly membership check'),
        };

        return $message->trans($translator, $locale);
    }
}
