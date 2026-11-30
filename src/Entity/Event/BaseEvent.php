<?php

namespace App\Entity\Event;

use App\Entity\Image;
use App\Validator\AvailableSlug;
use DateInterval;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\MappedSuperclass]
#[AvailableSlug]
abstract class BaseEvent
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Assert\NotNull]
    public ?DateTimeImmutable $startDate;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    public ?string $name = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $description {
        get => $this->description ?? '';
        set(?string $value) { $this->description = $value; }
    }

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    public ?string $location = null;

    #[ORM\ManyToOne(cascade: ['persist'])]
    public ?Image $image = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Assert\NotNull]
    public ?DateTimeImmutable $endDate = null;

    #[ORM\Column(nullable: true)]
    public ?int $subscriberLimit = null;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $memberPrice = 0;

    #[ORM\Column(nullable: true)]
    private ?int $guestPrice = null;

    #[ORM\Column]
    public bool $guestsAllowed = false;

    #[ORM\Column]
    public bool $published = true;

    /**
     * The event's own part of its link: /event/{slug}. Unique across events and series together,
     * since they share that space. Null for occurrences of a series, which are reached through the
     * series' slug and their date.
     */
    #[ORM\Column(length: 100, unique: true, nullable: true)]
    public ?string $slug = null;

    /**
     * The stored event or series this is an edit copy of (see draft()); never stored itself.
     */
    public private(set) ?self $draftOf = null;

    public function __construct()
    {
        $this->startDate = new DateTimeImmutable('tomorrow 18:00');
        $this->endDate = new DateTimeImmutable('tomorrow 20:00');
        $this->setTags(new ArrayCollection());
    }

    public function getDuration(): ?DateInterval
    {
        if ($this->startDate === null || $this->endDate === null) {
            return null;
        }

        return $this->startDate->diff($this->endDate);
    }

    #[Assert\Callback]
    public function validateEndDate(ExecutionContextInterface $context): void
    {
        if ($this->startDate !== null && $this->endDate !== null && $this->endDate <= $this->startDate) {
            $context->buildViolation('The end date must be after the start date.')
                ->atPath('endDate')
                ->addViolation();
        }
    }

    public function __toString(): string
    {
        // The name is empty while a form that cleared it is shown again with its errors
        return (string) $this->name;
    }

    public function __clone()
    {
        $this->id = null;
    }

    /**
     * A copy to edit, so the original survives until the changes are applied. It remembers the
     * original, so its unchanged slug does not count as taken by someone else.
     */
    public function draft(): static
    {
        $draft = clone $this;
        $draft->draftOf = $this;

        return $draft;
    }

    /**
     * The event or series a draft stands in for; itself for anything else.
     */
    public function original(): self
    {
        return $this->draftOf ?? $this;
    }

    /**
     * Parameters for the event_event_show route.
     *
     * @return array{slug: string, date?: string}
     */
    public abstract function routeParameters(): array;

    public abstract function getTags(): Collection;

    public abstract function setTags(Collection $tags): static;

    public abstract function addTag(Tag $tag): static;

    public abstract function removeTag(Tag $tag): static;

    public function getMemberPrice(): float
    {
        return $this->memberPrice / 100;
    }

    public function setMemberPrice(?float $memberPrice): static
    {
        $this->memberPrice = (int) (($memberPrice ?? 0) * 100);

        return $this;
    }

    public function getGuestPrice(): ?float
    {
        return $this->guestPrice ? $this->guestPrice / 100 : null;
    }

    public function setGuestPrice(?float $guestPrice): static
    {
        $this->guestPrice = $guestPrice !== null ? (int) ($guestPrice * 100) : null;

        return $this;
    }
}
