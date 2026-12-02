<?php

namespace App\Tests\Controller\Event;

use App\Controller\Event\EventView;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class EventViewTest extends TestCase
{
    public function testPhonesDefaultToTheList(): void
    {
        $chromium = new Request();
        $chromium->headers->set('Sec-CH-UA-Mobile', '?1');
        $safari = new Request(server: ['HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1']);
        $ipad = new Request(server: ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15']);

        self::assertSame(EventView::List, EventView::fromRequest($chromium));
        self::assertSame(EventView::List, EventView::fromRequest($safari));
        self::assertSame(EventView::Cards, EventView::fromRequest($ipad));
    }

    public function testPickedViewBeatsThePhoneDefault(): void
    {
        $request = new Request(['view' => 'cards']);
        $request->headers->set('Sec-CH-UA-Mobile', '?1');

        self::assertSame(EventView::Cards, EventView::fromRequest($request));
    }

    public function testDefaultsToCards(): void
    {
        self::assertSame(EventView::Cards, EventView::fromRequest(new Request()));
        self::assertNull(EventView::remember(new Request()));
    }

    public function testUrlWinsOverTheRememberedView(): void
    {
        $request = new Request(['view' => 'list'], cookies: [EventView::COOKIE => 'cards']);

        self::assertSame(EventView::List, EventView::fromRequest($request));
        self::assertSame('list', EventView::remember($request)?->getValue());
    }

    public function testUsesTheRememberedView(): void
    {
        $request = new Request(cookies: [EventView::COOKIE => 'list']);

        self::assertSame(EventView::List, EventView::fromRequest($request));
        self::assertNull(EventView::remember($request), 'Nothing new to remember');
    }

    public function testIgnoresUnknownViews(): void
    {
        $request = new Request(['view' => 'nonsense'], cookies: [EventView::COOKIE => 'other']);

        self::assertSame(EventView::Cards, EventView::fromRequest($request));
        self::assertNull(EventView::remember($request));
    }

    public function testEveryViewHasATemplate(): void
    {
        foreach (EventView::cases() as $view) {
            self::assertFileExists(dirname(__DIR__, 3) . '/templates/' . $view->template());
        }
    }
}
