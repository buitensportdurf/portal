<?php

namespace App\Slug;

use App\Entity\Event\BaseEvent;
use App\Repository\Event\EventRepository;
use App\Repository\Event\RecurringEventRepository;
use App\Repository\Event\RetiredSlugRepository;
use DateTimeImmutable;

/**
 * Decides whether an event or series may use a slug.
 *
 * Taken are: reserved words, the current slug of any other event or series, slugs handed out
 * earlier in the same flush, and old slugs that are still actively in use by someone else.
 */
class SlugAvailability
{
    /**
     * Slugs given out but not stored yet, so two new events in one flush don't get the same one.
     *
     * @var array<string, BaseEvent>
     */
    private array $claims = [];

    public function __construct(
        private readonly EventRepository          $events,
        private readonly RecurringEventRepository $series,
        private readonly RetiredSlugRepository    $retiredSlugs,
        private readonly ReservedSlugs            $reserved,
    ) {}

    public function isAvailable(string $slug, BaseEvent $owner, ?DateTimeImmutable $now = null): bool
    {
        $owner = $owner->original();
        if (!SlugGenerator::isWellFormed($slug) || $this->reserved->contains($slug)) {
            return false;
        }
        if (isset($this->claims[$slug]) && $this->claims[$slug] !== $owner) {
            return false;
        }
        foreach ([$this->events->findOneBy(['slug' => $slug]), $this->series->findOneBy(['slug' => $slug])] as $holder) {
            if ($holder !== null && $holder !== $owner) {
                return false;
            }
        }
        $retired = $this->retiredSlugs->findOneBy(['slug' => $slug]);

        return $retired === null || $retired->owner() === $owner || !$retired->isActive($now);
    }

    /**
     * Holds a slug for $owner until the next flush is done. Claiming for a draft (rather than its
     * original) keeps the slug from the original too.
     */
    public function claim(string $slug, BaseEvent $owner): void
    {
        $this->claims[$slug] = $owner;
    }

    /**
     * Once everything is stored the database answers for itself.
     */
    public function clearClaims(): void
    {
        $this->claims = [];
    }
}
