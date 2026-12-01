<?php

namespace App\Entity;

use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Translation\t;

/**
 * Push notifications about events someone subscribed to. Off until the member turns them on,
 * unlike emails: a phone buzzing uninvited is worse than an email.
 */
enum PushNotification: string
{
    case Reminder = 'reminder';
    case EventChanged = 'event_changed';

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Reminder => t('Reminder two days before an event'),
            self::EventChanged => t('Changes to the date, time or location, and cancellations'),
        };
    }
}
