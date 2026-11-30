<?php

namespace App\Tests\Command;

use App\Command\AssignEventSlugsCommand;
use App\Entity\Event\Event;
use App\Entity\Event\RecurringEvent;
use App\Repository\Event\EventRepository;
use App\Repository\Event\RecurringEventRepository;
use App\Repository\Event\RetiredSlugRepository;
use App\Slug\ReservedSlugs;
use App\Slug\SlugAssigner;
use App\Slug\SlugAvailability;
use App\Slug\SlugGenerator;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

class AssignEventSlugsCommandTest extends TestCase
{
    private function event(string $name, string $start): Event
    {
        $event = new Event();
        $event->name = $name;
        $event->startDate = new DateTimeImmutable($start);
        $event->endDate = $event->startDate->modify('+2 hours');

        return $event;
    }

    /**
     * @param list<Event>          $events events without a slug and series
     * @param list<RecurringEvent> $series series without a slug
     */
    private function runCommand(array $events, array $series, ?EntityManagerInterface $em = null): CommandTester
    {
        $eventRepository = $this->createStub(EventRepository::class);
        $eventRepository->method('findBy')->willReturn($events);
        $eventRepository->method('findOneBy')->willReturn(null);
        $seriesRepository = $this->createStub(RecurringEventRepository::class);
        $seriesRepository->method('findBy')->willReturn($series);
        $seriesRepository->method('findOneBy')->willReturn(null);
        $retired = $this->createStub(RetiredSlugRepository::class);
        $router = $this->createStub(RouterInterface::class);
        $router->method('getRouteCollection')->willReturn(new RouteCollection());

        $availability = new SlugAvailability($eventRepository, $seriesRepository, $retired, new ReservedSlugs($router));
        $command = new AssignEventSlugsCommand(
            $eventRepository,
            $seriesRepository,
            new SlugAssigner(new SlugGenerator(new AsciiSlugger()), $availability),
            $em ?? $this->createStub(EntityManagerInterface::class),
        );
        $tester = new CommandTester($command);
        $tester->execute([]);

        return $tester;
    }

    public function testOldestEventGetsThePlainName(): void
    {
        $later = $this->event('Weekend Ardennen', '2026-09-01');
        $earlier = $this->event('Weekend Ardennen', '2025-09-01');
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush');

        $tester = $this->runCommand([$later, $earlier], [], $em);

        self::assertSame('weekend-ardennen', $earlier->slug);
        self::assertSame('weekend-ardennen-2026', $later->slug);
        self::assertStringContainsString('Assigned 2 slugs', $tester->getDisplay());
    }

    public function testSeriesAndEventsShareTheSlugs(): void
    {
        $series = new RecurringEvent();
        $series->name = 'Bouwdag';
        $series->startDate = new DateTimeImmutable('2026-01-10');
        $event = $this->event('Bouwdag', '2026-03-01');

        $this->runCommand([$event], [$series]);

        self::assertSame('bouwdag', $series->slug);
        self::assertSame('bouwdag-2026', $event->slug);
    }

    public function testSeriesGetsThePlainNameBeforeAnOlderEvent(): void
    {
        $event = $this->event('Bouwdag', '2024-01-06');
        $series = new RecurringEvent();
        $series->name = 'Bouwdag';
        $series->startDate = new DateTimeImmutable('2024-03-02');

        $this->runCommand([$event], [$series]);

        self::assertSame('bouwdag', $series->slug);
        self::assertSame('bouwdag-2024', $event->slug);
    }

    public function testNothingToDo(): void
    {
        $tester = $this->runCommand([], []);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringNotContainsString('Assigned', $tester->getDisplay());
    }
}
