<?php

namespace App\Tests\Slug;

use App\Entity\Event\Event;
use App\Entity\Event\RecurringEvent;
use App\Entity\Event\RetiredSlug;
use App\Repository\Event\EventRepository;
use App\Repository\Event\RecurringEventRepository;
use App\Repository\Event\RetiredSlugRepository;
use App\Slug\ReservedSlugs;
use App\Slug\SlugAvailability;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

class SlugAvailabilityTest extends TestCase
{
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2027-06-01 12:00');
    }

    /**
     * @param array<string, Event>          $events  current event slugs
     * @param array<string, RecurringEvent> $series  current series slugs
     * @param array<string, RetiredSlug>    $retired old slugs
     */
    private function availability(array $events = [], array $series = [], array $retired = []): SlugAvailability
    {
        $lookup = fn(array $map) => fn(array $criteria) => $map[$criteria['slug']] ?? null;

        $eventRepository = $this->createStub(EventRepository::class);
        $eventRepository->method('findOneBy')->willReturnCallback($lookup($events));
        $seriesRepository = $this->createStub(RecurringEventRepository::class);
        $seriesRepository->method('findOneBy')->willReturnCallback($lookup($series));
        $retiredRepository = $this->createStub(RetiredSlugRepository::class);
        $retiredRepository->method('findOneBy')->willReturnCallback($lookup($retired));

        $routes = new RouteCollection();
        $routes->add('index', new Route('/event/index'));
        $router = $this->createStub(RouterInterface::class);
        $router->method('getRouteCollection')->willReturn($routes);

        return new SlugAvailability($eventRepository, $seriesRepository, $retiredRepository, new ReservedSlugs($router));
    }

    private function event(string $end = '2027-07-01 12:00'): Event
    {
        $event = new Event();
        $event->name = 'Event';
        $event->startDate = new DateTimeImmutable($end)->modify('-2 hours');
        $event->endDate = new DateTimeImmutable($end);

        return $event;
    }

    public function testFreeSlug(): void
    {
        self::assertTrue($this->availability()->isAvailable('abc', $this->event(), $this->now));
    }

    public function testMalformedSlug(): void
    {
        self::assertFalse($this->availability()->isAvailable('Abc def', $this->event(), $this->now));
        self::assertFalse($this->availability()->isAvailable('123', $this->event(), $this->now));
    }

    public function testReservedWord(): void
    {
        self::assertFalse($this->availability()->isAvailable('index', $this->event(), $this->now));
    }

    public function testTakenByAnotherEvent(): void
    {
        $availability = $this->availability(events: ['abc' => $this->event()]);

        self::assertFalse($availability->isAvailable('abc', $this->event(), $this->now));
    }

    public function testTakenByASeries(): void
    {
        $availability = $this->availability(series: ['abc' => new RecurringEvent()]);

        self::assertFalse($availability->isAvailable('abc', $this->event(), $this->now));
    }

    public function testOwnSlugIsAvailable(): void
    {
        $event = $this->event();
        $availability = $this->availability(events: ['abc' => $event]);

        self::assertTrue($availability->isAvailable('abc', $event, $this->now));
    }

    public function testDraftMayKeepTheSlugOfItsOriginal(): void
    {
        $series = new RecurringEvent();
        $availability = $this->availability(series: ['abc' => $series]);

        self::assertTrue($availability->isAvailable('abc', $series->draft(), $this->now));
        self::assertFalse($availability->isAvailable('abc', clone $series, $this->now));
    }

    public function testOldSlugOfAnEventThatIsNotOverIsTaken(): void
    {
        $availability = $this->availability(retired: ['abc' => new RetiredSlug('abc', $this->event('2027-07-01 12:00'))]);

        self::assertFalse($availability->isAvailable('abc', $this->event(), $this->now));
    }

    public function testOldSlugOfAnEventThatIsOverIsFree(): void
    {
        $availability = $this->availability(retired: ['abc' => new RetiredSlug('abc', $this->event('2027-05-01 12:00'))]);

        self::assertTrue($availability->isAvailable('abc', $this->event(), $this->now));
    }

    public function testOldSlugOfASeriesIsTaken(): void
    {
        $availability = $this->availability(retired: ['abc' => new RetiredSlug('abc', new RecurringEvent())]);

        self::assertFalse($availability->isAvailable('abc', $this->event(), $this->now));
    }

    public function testOwnOldSlugCanBeTakenBack(): void
    {
        $event = $this->event();
        $availability = $this->availability(retired: ['abc' => new RetiredSlug('abc', $event)]);

        self::assertTrue($availability->isAvailable('abc', $event, $this->now));
    }

    public function testClaimedSlugIsTakenForOthersOnly(): void
    {
        $availability = $this->availability();
        $first = $this->event();
        $availability->claim('abc', $first);

        self::assertTrue($availability->isAvailable('abc', $first, $this->now));
        self::assertFalse($availability->isAvailable('abc', $this->event(), $this->now));

        $availability->clearClaims();
        self::assertTrue($availability->isAvailable('abc', $this->event(), $this->now));
    }

    public function testSlugClaimedForADraftIsTakenForItsOriginal(): void
    {
        $series = new RecurringEvent();
        $availability = $this->availability(series: ['abc' => $series]);
        $availability->claim('abc', $series->draft());

        self::assertFalse($availability->isAvailable('abc', $series, $this->now));
    }
}
