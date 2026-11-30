<?php

namespace App\Slug;

use App\Entity\Event\Event;

/**
 * What a link to an event resolves to: the event to show, a redirect to where it lives now, or
 * nothing.
 */
final readonly class EventLink
{
    /**
     * @param array{slug: string, date?: string}|null $redirect event_event_show route parameters
     */
    private function __construct(
        public ?Event $event = null,
        public ?array $redirect = null,
        public bool   $permanent = false,
    ) {}

    public static function show(Event $event): self
    {
        return new self(event: $event);
    }

    /**
     * Permanent when the link itself is outdated; temporary when it is fine but leads somewhere
     * else as time goes by (the series link).
     */
    public static function redirect(array $parameters, bool $permanent): self
    {
        return new self(redirect: $parameters, permanent: $permanent);
    }

    public static function notFound(): self
    {
        return new self();
    }
}
