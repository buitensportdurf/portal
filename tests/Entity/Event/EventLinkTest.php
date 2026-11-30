<?php

namespace App\Tests\Entity\Event;

use App\Entity\Event\BaseEvent;
use App\Entity\Event\Event;
use App\Entity\Event\RecurringEvent;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The parts of events and series that make up their links.
 */
class EventLinkTest extends TestCase
{
    private function event(string $start, ?string $slug = null): Event
    {
        $event = new Event();
        $event->name = 'Training';
        $event->slug = $slug;
        $event->startDate = new DateTimeImmutable($start);
        $event->endDate = $event->startDate->modify('+90 minutes');

        return $event;
    }

    private function series(string ...$starts): RecurringEvent
    {
        $series = new RecurringEvent();
        $series->slug = 'training';
        foreach ($starts as $start) {
            $series->addEvent($this->event($start));
        }

        return $series;
    }

    public function testOneOffEventGoesByItsSlug(): void
    {
        self::assertSame(['slug' => 'weekend-ardennen'], $this->event('2027-06-01', 'weekend-ardennen')->routeParameters());
    }

    public function testOccurrenceGoesBySeriesAndDate(): void
    {
        $series = $this->series('2027-06-01 19:30', '2027-06-08 19:30');

        self::assertSame(['slug' => 'training', 'date' => '2027-06-08'], $series->getEvents()[1]->routeParameters());
    }

    public function testSecondOccurrenceOnADayAddsTheTime(): void
    {
        $series = $this->series('2027-06-01 09:00', '2027-06-01 19:30', '2027-06-08 19:30');

        self::assertSame('2027-06-01-0900', $series->getEvents()[0]->occurrenceKey());
        self::assertSame('2027-06-01-1930', $series->getEvents()[1]->occurrenceKey());
        self::assertSame('2027-06-08', $series->getEvents()[2]->occurrenceKey());
    }

    public function testDetachedOccurrenceWithASlugGoesByItsSlug(): void
    {
        $event = $this->event('2027-06-01 19:30', 'training-2027');
        $this->series()->addEvent($event);

        self::assertSame(['slug' => 'training-2027'], $event->routeParameters());
    }

    public function testEventWithoutSlugFallsBackToItsId(): void
    {
        $event = $this->event('2027-06-01');
        new ReflectionProperty(BaseEvent::class, 'id')->setValue($event, 12);

        self::assertSame(['slug' => '12'], $event->routeParameters());
    }

    public function testMatchesOccurrenceDate(): void
    {
        $event = $this->event('2027-06-09 19:30');
        $event->occurrenceStart = new DateTimeImmutable('2027-06-08 19:30');
        $this->series()->addEvent($event);

        self::assertTrue($event->matchesOccurrenceDate('2027-06-09'), 'the day it is on');
        self::assertTrue($event->matchesOccurrenceDate('2027-06-08'), 'the day it was planned on');
        self::assertFalse($event->matchesOccurrenceDate('2027-06-10'));
        self::assertFalse($event->matchesOccurrenceDate('2027-06-09-1930'), 'no time when it is alone that day');
    }

    public function testSeriesLink(): void
    {
        self::assertSame(['slug' => 'training'], $this->series()->routeParameters());
    }

    public function testDraftRemembersItsOriginal(): void
    {
        $series = $this->series();
        $series->slug = 'training';
        $draft = $series->draft();

        self::assertSame($series, $draft->original());
        self::assertSame($series, $series->original());
        self::assertSame('training', $draft->slug);
    }

    public function testCopyTemplateCopiesTheSlug(): void
    {
        $series = $this->series();
        $other = new RecurringEvent();
        $other->slug = 'dinsdagtraining';
        $other->name = 'Training';
        $other->startDate = new DateTimeImmutable('2027-06-01 19:30');
        $other->endDate = new DateTimeImmutable('2027-06-01 21:00');

        $series->copyTemplateFrom($other);

        self::assertSame('dinsdagtraining', $series->slug);
    }
}
