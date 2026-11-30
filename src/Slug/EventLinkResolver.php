<?php

namespace App\Slug;

use App\Entity\Event\Event;
use App\Entity\Event\RecurringEvent;
use App\Repository\Event\EventRepository;
use App\Repository\Event\RecurringEventRepository;
use App\Repository\Event\RetiredSlugRepository;
use DateTimeImmutable;

/**
 * Finds what /event/{slug} and /event/{slug}/{date} point at:
 *
 * - the event with that slug;
 * - for a series, its next occurrence, or with a date the occurrence on that date (also after it
 *   was taken out of the series);
 * - an event id, from links from before slugs existed;
 * - an old slug, which redirects to where its event or series is now.
 *
 * Any link that is not the event's current one redirects permanently to it.
 */
readonly class EventLinkResolver
{
    public function __construct(
        private EventRepository          $events,
        private RecurringEventRepository $series,
        private RetiredSlugRepository    $retiredSlugs,
    ) {}

    public function resolve(string $slug, ?string $date = null, ?DateTimeImmutable $now = null): EventLink
    {
        return $date === null ? $this->resolveSlug($slug, $now) : $this->resolveOccurrence($slug, $date);
    }

    private function resolveSlug(string $slug, ?DateTimeImmutable $now): EventLink
    {
        if ($event = $this->events->findOneBy(['slug' => $slug])) {
            return EventLink::show($event);
        }
        if ($series = $this->series->findOneBy(['slug' => $slug])) {
            $occurrence = $series->currentOccurrence($now);

            return $occurrence === null ? EventLink::notFound() : EventLink::redirect($occurrence->routeParameters(), false);
        }
        if (ctype_digit($slug) && $event = $this->events->find((int) $slug)) {
            return $this->canonical($event, ['slug' => $slug]);
        }
        if ($retired = $this->retiredSlugs->findOneBy(['slug' => $slug])) {
            return EventLink::redirect($retired->owner()->routeParameters(), true);
        }

        return EventLink::notFound();
    }

    private function resolveOccurrence(string $slug, string $date): EventLink
    {
        $series = $this->series->findOneBy(['slug' => $slug]);
        if ($series && $occurrence = self::occurrenceOn($series, $date)) {
            return $this->canonical($occurrence, ['slug' => $slug, 'date' => $date]);
        }
        // Taken out of the series since, and so on a link of its own now
        foreach ($series ? $this->events->findBy(['detachedFrom' => $series]) : [] as $event) {
            if ($event->startDate->format('Y-m-d') === substr($date, 0, 10)) {
                return EventLink::redirect($event->routeParameters(), true);
            }
        }
        // An old slug of this series, or of the series that was split off from it
        $retired = $this->retiredSlugs->findOneBy(['slug' => $slug]);
        if ($retired?->recurringEvent && $occurrence = self::occurrenceOn($retired->recurringEvent, $date)) {
            return EventLink::redirect($occurrence->routeParameters(), true);
        }

        return EventLink::notFound();
    }

    private function canonical(Event $event, array $requested): EventLink
    {
        $parameters = $event->routeParameters();

        return $parameters === $requested ? EventLink::show($event) : EventLink::redirect($parameters, true);
    }

    private static function occurrenceOn(RecurringEvent $series, string $date): ?Event
    {
        $events = $series->getEvents()->toArray();
        usort($events, fn(Event $a, Event $b) => $a->startDate <=> $b->startDate);
        foreach ($events as $event) {
            if ($event->matchesOccurrenceDate($date)) {
                return $event;
            }
        }

        return null;
    }
}
