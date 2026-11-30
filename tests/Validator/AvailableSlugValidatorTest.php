<?php

namespace App\Tests\Validator;

use App\Entity\Event\Event;
use App\Entity\Event\RecurringEvent;
use App\Repository\Event\EventRepository;
use App\Repository\Event\RecurringEventRepository;
use App\Repository\Event\RetiredSlugRepository;
use App\Slug\ReservedSlugs;
use App\Slug\SlugAvailability;
use App\Validator\AvailableSlug;
use App\Validator\AvailableSlugValidator;
use DateTimeImmutable;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<AvailableSlugValidator>
 */
class AvailableSlugValidatorTest extends ConstraintValidatorTestCase
{
    /** @var array<string, Event> */
    private array $events = [];

    protected function createValidator(): ConstraintValidatorInterface
    {
        $events = $this->createStub(EventRepository::class);
        $events->method('findOneBy')->willReturnCallback(fn(array $criteria) => $this->events[$criteria['slug']] ?? null);
        $series = $this->createStub(RecurringEventRepository::class);
        $retired = $this->createStub(RetiredSlugRepository::class);

        $routes = new RouteCollection();
        $routes->add('past', new Route('/event/past'));
        $router = $this->createStub(RouterInterface::class);
        $router->method('getRouteCollection')->willReturn($routes);
        $reserved = new ReservedSlugs($router);

        return new AvailableSlugValidator(new SlugAvailability($events, $series, $retired, $reserved), $reserved);
    }

    private function event(?string $slug): Event
    {
        $event = new Event();
        $event->slug = $slug;
        $event->endDate = new DateTimeImmutable('+1 day');

        return $event;
    }

    public function testNoSlugIsFine(): void
    {
        $this->validator->validate($this->event(null), new AvailableSlug());

        $this->assertNoViolation();
    }

    public function testFreeSlug(): void
    {
        $this->validator->validate($this->event('weekend-ardennen'), new AvailableSlug());

        $this->assertNoViolation();
    }

    public function testOwnSlug(): void
    {
        $event = $this->event('weekend-ardennen');
        $this->events['weekend-ardennen'] = $event;

        $this->validator->validate($event, new AvailableSlug());

        $this->assertNoViolation();
    }

    public function testMalformedSlug(): void
    {
        $constraint = new AvailableSlug();
        $this->validator->validate($this->event('2027'), $constraint);

        $this->buildViolation($constraint->malformedMessage)->atPath('property.path.slug')->assertRaised();
    }

    public function testReservedSlug(): void
    {
        $constraint = new AvailableSlug();
        $this->validator->validate($this->event('past'), $constraint);

        $this->buildViolation($constraint->reservedMessage)->atPath('property.path.slug')->assertRaised();
    }

    public function testSlugOfAnotherEvent(): void
    {
        $this->events['weekend-ardennen'] = $this->event('weekend-ardennen');
        $constraint = new AvailableSlug();

        $this->validator->validate($this->event('weekend-ardennen'), $constraint);

        $this->buildViolation($constraint->takenMessage)->atPath('property.path.slug')->assertRaised();
    }

    public function testSeriesDraftKeepsItsSlug(): void
    {
        $series = new RecurringEvent();
        $series->slug = 'training';
        $this->validator->validate($series->draft(), new AvailableSlug());

        $this->assertNoViolation();
    }
}
