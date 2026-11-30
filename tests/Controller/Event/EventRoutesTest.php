<?php

namespace App\Tests\Controller\Event;

use App\Controller\Event\LegacyEventUrlController;
use App\Tests\RestoresKernelSideEffects;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RouterInterface;

class EventRoutesTest extends KernelTestCase
{
    use RestoresKernelSideEffects;

    /**
     * Event pages sit directly under /event, next to calendar, subscription, question and
     * recurring_event; none of them may swallow another's paths.
     */
    public static function paths(): iterable
    {
        yield ['/event/index', 'event_event_index'];
        yield ['/event/past', 'event_event_past'];
        yield ['/event/new', 'event_event_new'];
        yield ['/event/12/show', 'event_event_show'];
        yield ['/event/12/edit', 'event_event_edit'];
        yield ['/event/calendar/index', 'event_calendar_index'];
        yield ['/event/calendar/all/cal.ics', 'event_calendar_all'];
        yield ['/event/subscription/subscribe/12', 'event_subscription_subscribe'];
        yield ['/event/subscription/12/edit', 'event_subscription_edit'];
        yield ['/event/question/create/12', 'event_question_create'];
        yield ['/event/recurring_event/index', 'event_recurring_event_index'];
        yield ['/event/recurring_event/new', 'event_recurring_event_new'];
        yield ['/event/recurring_event/3/show', 'event_recurring_event_show'];
        yield ['/event/event/12/show', 'legacy_event_event'];
    }

    #[DataProvider('paths')]
    public function testPathMatchesRoute(string $path, string $route): void
    {
        $router = self::getContainer()->get(RouterInterface::class);

        self::assertSame($route, $router->match($path)['_route']);
    }

    public function testShowLinkHasASingleEventPrefix(): void
    {
        $router = self::getContainer()->get(RouterInterface::class);

        self::assertSame('/event/12/show', $router->generate('event_event_show', ['id' => 12]));
    }

    public function testOldLinksMovePermanently(): void
    {
        $response = new LegacyEventUrlController()(Request::create('/event/event/12/show?view=list'), '12/show');

        self::assertSame(301, $response->getStatusCode());
        self::assertSame('/event/12/show?view=list', $response->getTargetUrl());
    }
}
