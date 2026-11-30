<?php

namespace App\Tests\Slug;

use App\Entity\Event\BaseEvent;
use App\Entity\Event\Event;
use App\Entity\Event\RecurringEvent;
use App\Entity\Event\RetiredSlug;
use App\Repository\Event\EventRepository;
use App\Repository\Event\RecurringEventRepository;
use App\Repository\Event\RetiredSlugRepository;
use App\Slug\EventLink;
use App\Slug\EventLinkResolver;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class EventLinkResolverTest extends TestCase
{
    /** @var array<string, Event> */
    private array $events = [];
    /** @var array<int, Event> */
    private array $eventsById = [];
    /** @var array<string, RecurringEvent> */
    private array $series = [];
    /** @var array<string, RetiredSlug> */
    private array $retired = [];
    /** @var list<Event> */
    private array $detached = [];

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-12-02 12:00');
    }

    private function resolve(string $slug, ?string $date = null): EventLink
    {
        $bySlug = fn(callable $map) => fn(array $criteria) => $map()[$criteria['slug']] ?? null;
        $events = $this->createStub(EventRepository::class);
        $events->method('findOneBy')->willReturnCallback($bySlug(fn() => $this->events));
        $events->method('find')->willReturnCallback(fn(int $id) => $this->eventsById[$id] ?? null);
        $events->method('findBy')->willReturnCallback(fn(array $criteria) => array_values(array_filter(
            [...$this->events, ...$this->eventsById, ...$this->detached],
            fn(Event $event) => $event->detachedFrom === $criteria['detachedFrom'],
        )));
        $series = $this->createStub(RecurringEventRepository::class);
        $series->method('findOneBy')->willReturnCallback($bySlug(fn() => $this->series));
        $retired = $this->createStub(RetiredSlugRepository::class);
        $retired->method('findOneBy')->willReturnCallback($bySlug(fn() => $this->retired));

        return new EventLinkResolver($events, $series, $retired)->resolve($slug, $date, $this->now);
    }

    private function event(?string $slug, string $start = '2026-12-10 10:00', ?int $id = null): Event
    {
        $event = new Event();
        $event->name = 'Event';
        $event->slug = $slug;
        $event->startDate = new DateTimeImmutable($start);
        $event->endDate = $event->startDate->modify('+2 hours');
        if ($id !== null) {
            new ReflectionProperty(BaseEvent::class, 'id')->setValue($event, $id);
            $this->eventsById[$id] = $event;
        }
        if ($slug !== null) {
            $this->events[$slug] = $event;
        }

        return $event;
    }

    /**
     * A weekly series on Tuesdays 19:30, from 2026-11-24 to 2026-12-15.
     */
    private function series(string $slug = 'training'): RecurringEvent
    {
        $series = new RecurringEvent();
        $series->name = 'Training';
        $series->slug = $slug;
        foreach (['2026-11-24', '2026-12-01', '2026-12-08', '2026-12-15'] as $day) {
            $occurrence = $this->event(null, $day . ' 19:30');
            $occurrence->occurrenceStart = $occurrence->startDate;
            $series->addEvent($occurrence);
        }
        $this->series[$slug] = $series;

        return $series;
    }

    private static function occurrence(RecurringEvent $series, string $day): Event
    {
        return $series->getEvents()->filter(fn(Event $event) => $event->startDate->format('Y-m-d') === $day)->first();
    }

    public function testEventBySlug(): void
    {
        $event = $this->event('weekend-ardennen');

        self::assertSame($event, $this->resolve('weekend-ardennen')->event);
    }

    public function testUnknownSlug(): void
    {
        $link = $this->resolve('nothing-here');

        self::assertNull($link->event);
        self::assertNull($link->redirect);
    }

    public function testSeriesLeadsToTheNextOccurrence(): void
    {
        $this->series();

        $link = $this->resolve('training');

        self::assertSame(['slug' => 'training', 'date' => '2026-12-08'], $link->redirect);
        self::assertFalse($link->permanent, 'the series link leads somewhere else every week');
    }

    public function testSeriesLeadsToAnOccurrenceThatIsStillGoingOn(): void
    {
        $this->series();
        $this->now = new DateTimeImmutable('2026-12-08 20:00');

        self::assertSame(['slug' => 'training', 'date' => '2026-12-08'], $this->resolve('training')->redirect);
    }

    public function testSeriesSkipsCancelledAndUnpublishedOccurrences(): void
    {
        $series = $this->series();
        self::occurrence($series, '2026-12-08')->cancelledAt = $this->now;
        self::occurrence($series, '2026-12-15')->published = false;

        // Nothing visible ahead, so the last visible one
        self::assertSame(['slug' => 'training', 'date' => '2026-12-01'], $this->resolve('training')->redirect);
    }

    public function testSeriesThatIsOverLeadsToItsLastOccurrence(): void
    {
        $this->series();
        $this->now = new DateTimeImmutable('2027-06-01');

        self::assertSame(['slug' => 'training', 'date' => '2026-12-15'], $this->resolve('training')->redirect);
    }

    public function testSeriesWithoutOccurrences(): void
    {
        $series = new RecurringEvent();
        $series->slug = 'training';
        $this->series['training'] = $series;

        $link = $this->resolve('training');

        self::assertNull($link->event);
        self::assertNull($link->redirect);
    }

    public function testOccurrenceByDate(): void
    {
        $series = $this->series();

        self::assertSame(self::occurrence($series, '2026-12-01'), $this->resolve('training', '2026-12-01')->event);
    }

    public function testDateWithoutOccurrence(): void
    {
        $this->series();

        $link = $this->resolve('training', '2026-12-02');

        self::assertNull($link->event);
        self::assertNull($link->redirect);
    }

    public function testDateOnAnEventThatIsNoSeries(): void
    {
        $this->event('weekend-ardennen');

        self::assertNull($this->resolve('weekend-ardennen', '2026-12-10')->event);
    }

    public function testRescheduledOccurrenceIsFoundByItsPlannedDate(): void
    {
        $series = $this->series();
        $moved = self::occurrence($series, '2026-12-08');
        $moved->startDate = new DateTimeImmutable('2026-12-09 19:30');

        $link = $this->resolve('training', '2026-12-08');

        self::assertSame(['slug' => 'training', 'date' => '2026-12-09'], $link->redirect);
        self::assertTrue($link->permanent);
        self::assertSame($moved, $this->resolve('training', '2026-12-09')->event);
    }

    public function testTwoOccurrencesOnOneDayAreToldApartByTime(): void
    {
        $series = $this->series();
        $evening = self::occurrence($series, '2026-12-08');
        $morning = $this->event(null, '2026-12-08 09:00');
        $series->addEvent($morning);

        self::assertSame($morning, $this->resolve('training', '2026-12-08-0900')->event);
        self::assertSame($evening, $this->resolve('training', '2026-12-08-1930')->event);
        // A plain date goes to the first one that day
        self::assertSame(['slug' => 'training', 'date' => '2026-12-08-0900'], $this->resolve('training', '2026-12-08')->redirect);
    }

    public function testDetachedOccurrenceIsFoundByItsOldDate(): void
    {
        $series = $this->series();
        $detached = self::occurrence($series, '2026-12-08');
        $series->removeEvent($detached);
        $detached->detachedFrom = $series;
        $detached->slug = 'training-2026';
        $this->detached[] = $detached;

        $link = $this->resolve('training', '2026-12-08');

        self::assertSame(['slug' => 'training-2026'], $link->redirect);
        self::assertTrue($link->permanent);
        self::assertNull($this->resolve('training', '2026-12-09')->redirect);
    }

    public function testOldEventIdRedirectsToTheSlug(): void
    {
        $this->event('weekend-ardennen', id: 12);

        $link = $this->resolve('12');

        self::assertSame(['slug' => 'weekend-ardennen'], $link->redirect);
        self::assertTrue($link->permanent);
    }

    public function testOldOccurrenceIdRedirectsToItsDate(): void
    {
        $series = $this->series();
        $occurrence = self::occurrence($series, '2026-12-01');
        new ReflectionProperty(BaseEvent::class, 'id')->setValue($occurrence, 40);
        $this->eventsById[40] = $occurrence;

        self::assertSame(['slug' => 'training', 'date' => '2026-12-01'], $this->resolve('40')->redirect);
    }

    public function testEventWithoutSlugIsShownByItsId(): void
    {
        $event = $this->event(null, id: 12);

        self::assertSame($event, $this->resolve('12')->event);
    }

    public function testUnknownId(): void
    {
        self::assertNull($this->resolve('99')->event);
    }

    public function testOldEventSlugRedirects(): void
    {
        $event = $this->event('ardennen');
        $this->retired['weekend-ardennen'] = new RetiredSlug('weekend-ardennen', $event);

        $link = $this->resolve('weekend-ardennen');

        self::assertSame(['slug' => 'ardennen'], $link->redirect);
        self::assertTrue($link->permanent);
    }

    public function testOldSeriesSlugRedirectsToTheSeries(): void
    {
        $series = $this->series('dinsdagtraining');
        $this->retired['training'] = new RetiredSlug('training', $series);

        self::assertSame(['slug' => 'dinsdagtraining'], $this->resolve('training')->redirect);
    }

    public function testOldSeriesSlugWithDateRedirectsToTheOccurrence(): void
    {
        $series = $this->series('dinsdagtraining');
        $this->retired['training'] = new RetiredSlug('training', $series);

        $link = $this->resolve('training', '2026-12-01');

        self::assertSame(['slug' => 'dinsdagtraining', 'date' => '2026-12-01'], $link->redirect);
        self::assertTrue($link->permanent);
    }

    public function testAfterASplitOldDatesAreFoundInTheOldSeries(): void
    {
        // The new series took over "training" from 2026-12-08; the old one is "training-2026" now
        $old = $this->series('training-2026');
        $new = new RecurringEvent();
        $new->slug = 'training';
        $this->series['training'] = $new;
        foreach ([self::occurrence($old, '2026-12-08'), self::occurrence($old, '2026-12-15')] as $event) {
            $old->removeEvent($event);
            $new->addEvent($event);
        }
        $this->retired['training'] = new RetiredSlug('training', $old);

        self::assertSame(['slug' => 'training-2026', 'date' => '2026-12-01'], $this->resolve('training', '2026-12-01')->redirect);
        self::assertSame(self::occurrence($new, '2026-12-08'), $this->resolve('training', '2026-12-08')->event);
        self::assertSame(['slug' => 'training', 'date' => '2026-12-08'], $this->resolve('training')->redirect);
    }

    public function testOldEventSlugWithDateIsNotFound(): void
    {
        $this->retired['weekend-ardennen'] = new RetiredSlug('weekend-ardennen', $this->event('ardennen'));

        self::assertNull($this->resolve('weekend-ardennen', '2026-12-10')->redirect);
    }
}
