<?php

namespace App\Tests\Slug;

use App\Slug\ReservedSlugs;
use App\Tests\RestoresKernelSideEffects;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

class ReservedSlugsTest extends KernelTestCase
{
    use RestoresKernelSideEffects;

    public function testTakesFirstFixedSegmentUnderEvent(): void
    {
        $routes = new RouteCollection();
        $routes->add('a', new Route('/event/index'));
        $routes->add('b', new Route('/event/calendar/all/cal.ics'));
        $routes->add('c', new Route('/event/calendar/tag/{tag}/cal.ics'));
        $routes->add('d', new Route('/event/{slug}/{date}'));
        $routes->add('e', new Route('/event/{id}/edit'));
        $routes->add('f', new Route('/admin/event'));
        $routes->add('g', new Route('/eventual'));
        $routes->add('h', new Route('/event'));
        $router = $this->createStub(RouterInterface::class);
        $router->method('getRouteCollection')->willReturn($routes);

        $reserved = new ReservedSlugs($router);

        self::assertSame(['index', 'calendar'], $reserved->all());
        self::assertTrue($reserved->contains('calendar'));
        self::assertFalse($reserved->contains('edit'));
        self::assertFalse($reserved->contains('admin'));
    }

    public function testReservesTheRealEventPages(): void
    {
        $reserved = self::getContainer()->get(ReservedSlugs::class);

        foreach (['index', 'past', 'new', 'calendar', 'subscription', 'question', 'recurring_event', 'event'] as $word) {
            self::assertTrue($reserved->contains($word), $word);
        }
        self::assertFalse($reserved->contains('weekend-ardennen'));
    }
}
