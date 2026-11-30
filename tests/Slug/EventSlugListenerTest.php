<?php

namespace App\Tests\Slug;

use App\Entity\Event\Event;
use App\Entity\Event\RecurringEvent;
use App\Entity\Event\RetiredSlug;
use App\Entity\User;
use App\Repository\Event\EventRepository;
use App\Repository\Event\RecurringEventRepository;
use App\Repository\Event\RetiredSlugRepository;
use App\Slug\EventSlugListener;
use App\Slug\ReservedSlugs;
use App\Slug\SlugAssigner;
use App\Slug\SlugAvailability;
use App\Slug\SlugGenerator;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Runs the listener against a fake unit of work: what is being inserted and updated, with which
 * slug changes, and records what the listener persists and removes.
 */
class EventSlugListenerTest extends TestCase
{
    /** @var array<string, Event> */
    private array $currentEvents = [];
    /** @var array<string, RetiredSlug> */
    private array $retired = [];

    /** @var list<object> */
    private array $inserts = [];
    /** @var list<object> */
    private array $updates = [];
    /** @var array<int, array<string, array{mixed, mixed}>> */
    private array $changeSets = [];

    /** @var list<object> */
    private array $persisted = [];
    /** @var list<object> */
    private array $removed = [];

    private SlugAvailability $availability;
    private RetiredSlugRepository $retiredRepository;

    protected function setUp(): void
    {
        $lookup = fn(callable $map) => fn(array $criteria) => $map()[$criteria['slug']] ?? null;
        $events = $this->createStub(EventRepository::class);
        $events->method('findOneBy')->willReturnCallback($lookup(fn() => $this->currentEvents));
        $series = $this->createStub(RecurringEventRepository::class);
        $series->method('findOneBy')->willReturn(null);
        $retired = $this->createStub(RetiredSlugRepository::class);
        $retired->method('findOneBy')->willReturnCallback($lookup(fn() => $this->retired));
        $this->retiredRepository = $retired;

        $router = $this->createStub(RouterInterface::class);
        $router->method('getRouteCollection')->willReturn(new RouteCollection());

        $this->availability = new SlugAvailability($events, $series, $retired, new ReservedSlugs($router));
    }

    private function listener(): EventSlugListener
    {
        return new EventSlugListener(
            new SlugAssigner(new SlugGenerator(new AsciiSlugger()), $this->availability),
            $this->availability,
            $this->retiredRepository,
        );
    }

    private function flush(): void
    {
        $uow = $this->createStub(UnitOfWork::class);
        $uow->method('getScheduledEntityInsertions')->willReturnCallback(fn() => $this->inserts);
        $uow->method('getScheduledEntityUpdates')->willReturnCallback(fn() => $this->updates);
        $uow->method('isScheduledForInsert')->willReturnCallback(fn(object $entity) => in_array($entity, $this->inserts, true));
        $uow->method('getEntityChangeSet')->willReturnCallback(fn(object $entity) => $this->changeSets[spl_object_id($entity)] ?? []);
        $uow->method('recomputeSingleEntityChangeSet')->willReturnCallback(function (ClassMetadata $meta, object $entity) {
            $this->changeSets[spl_object_id($entity)]['slug'] = [null, $entity->slug];
        });

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getUnitOfWork')->willReturn($uow);
        $em->method('getClassMetadata')->willReturn($this->createStub(ClassMetadata::class));
        $em->method('persist')->willReturnCallback(function (object $entity) {
            $this->persisted[] = $entity;
        });
        $em->method('remove')->willReturnCallback(function (object $entity) {
            $this->removed[] = $entity;
        });

        $listener = $this->listener();
        $listener->onFlush(new OnFlushEventArgs($em));
        $listener->postFlush(new PostFlushEventArgs($em));
    }

    private function event(string $name = 'Weekend Ardennen', string $start = '2027-07-01 10:00', ?string $slug = null): Event
    {
        $event = new Event();
        $event->name = $name;
        $event->startDate = new DateTimeImmutable($start);
        $event->endDate = $event->startDate->modify('+2 hours');
        $event->slug = $slug;

        return $event;
    }

    private function slugChange(object $entity, ?string $old, ?string $new): void
    {
        $this->changeSets[spl_object_id($entity)]['slug'] = [$old, $new];
    }

    public function testNewEventGetsASlug(): void
    {
        $event = $this->event();
        $this->inserts = [$event];

        $this->flush();

        self::assertSame('weekend-ardennen', $event->slug);
        self::assertSame([], $this->persisted);
        self::assertSame([], $this->removed);
    }

    public function testNewEventWithATakenNameGetsTheYear(): void
    {
        $this->currentEvents['weekend-ardennen'] = $this->event(slug: 'weekend-ardennen');
        $event = $this->event();
        $this->inserts = [$event];

        $this->flush();

        self::assertSame('weekend-ardennen-2027', $event->slug);
    }

    public function testTwoNewEventsWithTheSameNameInOneFlush(): void
    {
        $first = $this->event(start: '2027-07-01 10:00');
        $second = $this->event(start: '2027-07-08 10:00');
        $this->inserts = [$first, $second];

        $this->flush();

        self::assertSame('weekend-ardennen', $first->slug);
        self::assertSame('weekend-ardennen-2027', $second->slug);
    }

    public function testNewEventKeepsTheSlugItWasGiven(): void
    {
        $event = $this->event(slug: 'ardennen');
        $this->inserts = [$event];
        $this->slugChange($event, null, 'ardennen');

        $this->flush();

        self::assertSame('ardennen', $event->slug);
    }

    public function testNewSeriesGetsASlug(): void
    {
        $series = new RecurringEvent();
        $series->name = 'Training';
        $series->startDate = new DateTimeImmutable('2027-01-05 19:30');
        $this->inserts = [$series];

        $this->flush();

        self::assertSame('training', $series->slug);
    }

    public function testOccurrenceGetsNoSlug(): void
    {
        $series = new RecurringEvent();
        $series->slug = 'training';
        $occurrence = $this->event('Training');
        $series->addEvent($occurrence);
        $this->inserts = [$occurrence];

        $this->flush();

        self::assertNull($occurrence->slug);
    }

    public function testDetachedOccurrenceGetsASlug(): void
    {
        $occurrence = $this->event('Training', '2027-03-02 19:30');
        $this->updates = [$occurrence];
        $this->changeSets[spl_object_id($occurrence)] = ['recurringEvent' => [new RecurringEvent(), null]];

        $this->flush();

        self::assertSame('training', $occurrence->slug);
    }

    public function testChangedSlugKeepsTheOldOne(): void
    {
        $event = $this->event(slug: 'ardennen');
        $this->updates = [$event];
        $this->slugChange($event, 'weekend-ardennen', 'ardennen');

        $this->flush();

        self::assertCount(1, $this->persisted);
        $retired = $this->persisted[0];
        self::assertInstanceOf(RetiredSlug::class, $retired);
        self::assertSame('weekend-ardennen', $retired->slug);
        self::assertSame($event, $retired->owner());
    }

    public function testEmptiedSlugGetsANewOneAndKeepsTheOldOne(): void
    {
        // Doctrine's recomputed changeset starts from null here; the slug from before must not get lost
        $event = $this->event(slug: null);
        $this->updates = [$event];
        $this->slugChange($event, 'ardennen', null);

        $this->flush();

        self::assertSame('weekend-ardennen', $event->slug);
        self::assertCount(1, $this->persisted);
        self::assertSame('ardennen', $this->persisted[0]->slug);
        self::assertSame($event, $this->persisted[0]->owner());
    }

    public function testSplitGivesTheOldSeriesANewSlugAndKeepsItsOldOne(): void
    {
        // First flush of a split: the new series has claimed "training", the old one let go of it
        $oldSeries = new RecurringEvent();
        $oldSeries->name = 'Training';
        $oldSeries->startDate = new DateTimeImmutable('2026-01-06 19:30');
        $this->availability->claim('training', $oldSeries->draft());
        $this->updates = [$oldSeries];
        $this->slugChange($oldSeries, 'training', null);

        $this->flush();

        self::assertSame('training-2026', $oldSeries->slug);
        self::assertCount(1, $this->persisted);
        self::assertSame('training', $this->persisted[0]->slug);
        self::assertSame($oldSeries, $this->persisted[0]->owner());
    }

    public function testUnchangedSlugRetiresNothing(): void
    {
        $event = $this->event(slug: 'ardennen');
        $this->updates = [$event];
        $this->changeSets[spl_object_id($event)] = ['name' => ['Ardennen', 'Weekend Ardennen']];

        $this->flush();

        self::assertSame('ardennen', $event->slug);
        self::assertSame([], $this->persisted);
        self::assertSame([], $this->removed);
    }

    public function testTakingBackOwnOldSlugRemovesItFromTheOldSlugs(): void
    {
        $event = $this->event(slug: 'weekend-ardennen');
        $old = new RetiredSlug('weekend-ardennen', $event);
        $this->retired['weekend-ardennen'] = $old;
        $this->updates = [$event];
        $this->slugChange($event, 'ardennen', 'weekend-ardennen');

        $this->flush();

        self::assertSame([$old], $this->removed);
        self::assertCount(1, $this->persisted);
        self::assertSame('ardennen', $this->persisted[0]->slug);
    }

    public function testReusingAnOldSlugOfAnEventThatIsOver(): void
    {
        $over = $this->event(start: '2020-01-01 10:00');
        $old = new RetiredSlug('weekend-ardennen', $over);
        $this->retired['weekend-ardennen'] = $old;
        $event = $this->event();
        $this->inserts = [$event];

        $this->flush();

        self::assertSame('weekend-ardennen', $event->slug);
        self::assertSame([$old], $this->removed);
    }

    public function testOldSlugOfAnEventThatIsNotOverIsSkipped(): void
    {
        $this->retired['weekend-ardennen'] = new RetiredSlug('weekend-ardennen', $this->event(start: '2099-01-01 10:00'));
        $event = $this->event();
        $this->inserts = [$event];

        $this->flush();

        self::assertSame('weekend-ardennen-2027', $event->slug);
        self::assertSame([], $this->removed);
    }

    public function testSplitKeepsTheOldSeriesHoldOnItsOldSlug(): void
    {
        $oldSeries = new RecurringEvent();
        $old = new RetiredSlug('training', $oldSeries);
        $this->retired['training'] = $old;
        $newSeries = $oldSeries->draft();
        $newSeries->slug = 'training';
        $this->inserts = [$newSeries];

        $this->flush();

        self::assertSame([], $this->removed);
        self::assertSame($oldSeries, $old->owner());
    }

    public function testRetiringASlugThatIsAlreadyRetiredHandsTheRowOver(): void
    {
        $previous = new RecurringEvent();
        $row = new RetiredSlug('training', $previous, new DateTimeImmutable('2026-01-01'));
        $this->retired['training'] = $row;
        $series = new RecurringEvent();
        $series->slug = 'training-2027';
        $this->updates = [$series];
        $this->slugChange($series, 'training', 'training-2027');

        $this->flush();

        self::assertSame([], $this->persisted);
        self::assertSame([], $this->removed);
        self::assertSame($series, $row->owner());
    }

    public function testSwappingBackAndForthInOneFlushNeverDeletesAndInsertsTheSameSlug(): void
    {
        // A takes its old slug "x" back while B gives "x" up: the row goes to B instead of being deleted
        $a = $this->event('A', slug: 'x');
        $row = new RetiredSlug('x', $a);
        $this->retired['x'] = $row;
        $b = $this->event('B', slug: 'y');
        $this->updates = [$a, $b];
        $this->slugChange($a, 'z', 'x');
        $this->slugChange($b, 'x', 'y');

        $this->flush();

        self::assertNotContains($row, $this->removed);
        self::assertSame($b, $row->owner());
    }

    public function testIgnoresOtherEntities(): void
    {
        $this->inserts = [new User()];

        $this->flush();

        self::assertSame([], $this->persisted);
        self::assertSame([], $this->removed);
    }

    public function testClaimsAreClearedAfterTheFlush(): void
    {
        $event = $this->event();
        $this->inserts = [$event];

        $this->flush();

        self::assertTrue($this->availability->isAvailable('weekend-ardennen', $this->event()));
    }
}
