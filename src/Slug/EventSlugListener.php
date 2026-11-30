<?php

namespace App\Slug;

use App\Entity\Event\BaseEvent;
use App\Entity\Event\Event;
use App\Entity\Event\RecurringEvent;
use App\Entity\Event\RetiredSlug;
use App\Repository\Event\RetiredSlugRepository;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnClearEventArgs;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Keeps slugs in order whenever events or series are stored, wherever that happens (forms,
 * series generation, admin):
 *
 * - a new series or one-off event, or an occurrence taken out of its series, gets a slug;
 * - a changed slug keeps the old one as a RetiredSlug, so shared links still lead there;
 * - taking an old slug back, or one whose event is over, removes it from the old slugs.
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
#[AsDoctrineListener(event: Events::onClear)]
readonly class EventSlugListener
{
    public function __construct(
        private SlugAssigner          $assigner,
        private SlugAvailability      $availability,
        private RetiredSlugRepository $retiredSlugs,
    ) {}

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $now = new DateTimeImmutable();

        /** @var array<string, Event|RecurringEvent> $taken */
        $taken = [];
        /** @var list<array{string, Event|RecurringEvent}> $retired */
        $retired = [];
        foreach ([...$uow->getScheduledEntityInsertions(), ...$uow->getScheduledEntityUpdates()] as $event) {
            if (!$event instanceof BaseEvent) {
                continue;
            }
            // Read before assigning: recomputing the changeset forgets the slug from before this flush
            $change = $uow->getEntityChangeSet($event)['slug'] ?? null;
            if ($this->assigner->assign($event, $now)) {
                $uow->recomputeSingleEntityChangeSet($em->getClassMetadata($event::class), $event);
                $change = [$change[0] ?? null, $event->slug];
            }

            $isNew = $uow->isScheduledForInsert($event);
            if ($event->slug !== null && ($isNew || $change !== null)) {
                $taken[$event->slug] = $event;
            }
            if (!$isNew && $change !== null && $change[0] !== null && $change[0] !== $event->slug) {
                $retired[] = [$change[0], $event];
            }
        }

        /** @var array<string, RetiredSlug> $remove */
        $remove = [];
        foreach ($taken as $slug => $owner) {
            $row = $this->retiredSlugs->findOneBy(['slug' => $slug]);
            // An active old slug of someone else is only taken over by a series split, which keeps it
            if ($row !== null && ($row->owner() === $owner || !$row->isActive($now))) {
                $remove[$slug] = $row;
            }
        }

        foreach ($retired as [$slug, $owner]) {
            $this->retire($em, $slug, $owner, $now);
            // Pointing the row at its new owner beats deleting it and inserting it again in one flush
            unset($remove[$slug]);
        }

        foreach ($remove as $row) {
            $em->remove($row);
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        $this->availability->clearClaims();
    }

    public function onClear(OnClearEventArgs $args): void
    {
        $this->availability->clearClaims();
    }

    private function retire(EntityManagerInterface $em, string $slug, Event|RecurringEvent $owner, DateTimeImmutable $now): void
    {
        $uow = $em->getUnitOfWork();
        $meta = $em->getClassMetadata(RetiredSlug::class);
        $row = $this->retiredSlugs->findOneBy(['slug' => $slug]);
        if ($row === null) {
            $row = new RetiredSlug($slug, $owner, $now);
            $em->persist($row);
        } else {
            $row->pointTo($owner, $now);
        }
        $uow->computeChangeSet($meta, $row);
    }
}
