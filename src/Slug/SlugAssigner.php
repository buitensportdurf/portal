<?php

namespace App\Slug;

use App\Entity\Event\BaseEvent;
use App\Entity\Event\Event;
use DateTimeImmutable;

/**
 * Gives events and series that need a slug a free one, generated from their name and start date.
 */
readonly class SlugAssigner
{
    public function __construct(
        private SlugGenerator    $generator,
        private SlugAvailability $availability,
    ) {}

    /**
     * Every series and one-off event has a slug; an occurrence goes by its series' slug instead.
     */
    public static function needsSlug(BaseEvent $event): bool
    {
        return $event->slug === null && !($event instanceof Event && $event->recurringEvent !== null);
    }

    /**
     * @return bool whether a slug was assigned
     */
    public function assign(BaseEvent $event, ?DateTimeImmutable $now = null): bool
    {
        if (!self::needsSlug($event)) {
            return false;
        }

        $event->slug = $this->generator->generate(
            (string) $event->name,
            $event->startDate ?? $now ?? new DateTimeImmutable(),
            fn(string $slug) => $this->availability->isAvailable($slug, $event, $now),
        );
        $this->availability->claim($event->slug, $event);

        return true;
    }
}
