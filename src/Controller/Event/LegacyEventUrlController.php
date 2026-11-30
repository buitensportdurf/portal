<?php

namespace App\Controller\Event;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Event pages used to live under /event/event/. Links to them are still out there in sent mails,
 * chats and bookmarks, so they move permanently to the same path without the double /event.
 */
class LegacyEventUrlController
{
    #[Route('/event/event/{path}', name: 'legacy_event_event', requirements: ['path' => '.+'], methods: ['GET'])]
    public function __invoke(Request $request, string $path): RedirectResponse
    {
        $query = $request->getQueryString();

        return new RedirectResponse(
            '/event/' . $path . ($query === null ? '' : '?' . $query),
            Response::HTTP_MOVED_PERMANENTLY,
        );
    }
}
