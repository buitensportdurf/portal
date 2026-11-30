<?php

namespace App\Entity\Event;

use App\Repository\Event\RetiredSlugRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * A slug an event or series used to have, so links shared before the change still lead there.
 *
 * Once it is no longer actively in use (its event is over), another event may take it. Deleting the
 * event or series deletes its old slugs too.
 */
#[ORM\Entity(repositoryClass: RetiredSlugRepository::class)]
class RetiredSlug
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: 100, unique: true)]
    public private(set) string $slug;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public private(set) ?Event $event = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public private(set) ?RecurringEvent $recurringEvent = null;

    #[ORM\Column(type: 'datetime_immutable')]
    public private(set) DateTimeImmutable $retiredAt;

    public function __construct(string $slug, Event|RecurringEvent $owner, ?DateTimeImmutable $retiredAt = null)
    {
        $this->slug = $slug;
        $this->retiredAt = $retiredAt ?? new DateTimeImmutable();
        $this->pointTo($owner);
    }

    /**
     * Hands the old slug to another owner, for when it was retired again by someone else.
     */
    public function pointTo(Event|RecurringEvent $owner, ?DateTimeImmutable $retiredAt = null): void
    {
        $this->event = $owner instanceof Event ? $owner : null;
        $this->recurringEvent = $owner instanceof RecurringEvent ? $owner : null;
        if ($retiredAt !== null) {
            $this->retiredAt = $retiredAt;
        }
    }

    public function owner(): Event|RecurringEvent
    {
        return $this->event ?? $this->recurringEvent;
    }

    /**
     * Whether old links still matter enough to keep the slug from others: for an event until it is
     * over, for a series as long as it exists.
     */
    public function isActive(?DateTimeImmutable $now = null): bool
    {
        if ($this->recurringEvent !== null) {
            return true;
        }

        return $this->event->endDate >= ($now ?? new DateTimeImmutable());
    }
}
