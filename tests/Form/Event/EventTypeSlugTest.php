<?php

namespace App\Tests\Form\Event;

use App\Entity\Event\Event;
use App\Entity\Event\RecurringEvent;
use App\Form\Event\BaseEventType;
use PHPUnit\Framework\TestCase;

/**
 * Which event forms get the link field.
 */
class EventTypeSlugTest extends TestCase
{
    public function testEventHasItsOwnLink(): void
    {
        self::assertTrue(BaseEventType::hasOwnLink(new Event()));
    }

    public function testSeriesHasItsOwnLink(): void
    {
        self::assertTrue(BaseEventType::hasOwnLink(new RecurringEvent()));
        self::assertTrue(BaseEventType::hasOwnLink(new RecurringEvent()->draft()));
    }

    public function testOccurrenceHasNoLinkOfItsOwn(): void
    {
        $occurrence = new Event();
        new RecurringEvent()->addEvent($occurrence);

        self::assertFalse(BaseEventType::hasOwnLink($occurrence));
    }

    public function testNewFormWithoutData(): void
    {
        self::assertTrue(BaseEventType::hasOwnLink(null));
    }
}
