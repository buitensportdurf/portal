<?php

namespace App\Tests\Entity\Event;

use App\Entity\Event\Event;
use App\Entity\Event\RecurringEvent;
use App\Entity\Event\RetiredSlug;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class RetiredSlugTest extends TestCase
{
    private function event(string $end): Event
    {
        $event = new Event();
        $event->endDate = new DateTimeImmutable($end);

        return $event;
    }

    public function testEventSlugIsActiveUntilTheEventIsOver(): void
    {
        $retired = new RetiredSlug('abc', $this->event('2027-06-01 20:00'));

        self::assertTrue($retired->isActive(new DateTimeImmutable('2027-06-01 19:00')));
        self::assertTrue($retired->isActive(new DateTimeImmutable('2027-06-01 20:00')));
        self::assertFalse($retired->isActive(new DateTimeImmutable('2027-06-01 20:01')));
    }

    public function testSeriesSlugStaysActive(): void
    {
        $retired = new RetiredSlug('abc', new RecurringEvent());

        self::assertTrue($retired->isActive(new DateTimeImmutable('2099-01-01')));
    }

    public function testPointsToItsOwner(): void
    {
        $event = $this->event('2027-06-01');
        $series = new RecurringEvent();
        $retired = new RetiredSlug('abc', $event, new DateTimeImmutable('2027-01-01'));

        self::assertSame($event, $retired->owner());
        self::assertNull($retired->recurringEvent);

        $retired->pointTo($series, new DateTimeImmutable('2027-02-01'));

        self::assertSame($series, $retired->owner());
        self::assertNull($retired->event);
        self::assertEquals(new DateTimeImmutable('2027-02-01'), $retired->retiredAt);
    }
}
