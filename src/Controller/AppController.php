<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What makes the portal installable as an app: the manifest, the service worker and the page it
 * shows without a connection. Served from here rather than public/, so they can point at the
 * hashed asset URLs and be translated.
 */
class AppController extends AbstractController
{
    #[Route('/manifest.webmanifest', name: 'app_manifest', methods: ['GET'])]
    public function manifest(): Response
    {
        $response = $this->render('app/manifest.webmanifest.twig');
        $response->headers->set('Content-Type', 'application/manifest+json');

        return $response;
    }

    /**
     * At the root, so it may handle every page of the site. Its version is a hash of the offline
     * page, which holds the hashed asset URLs: a deploy that changes an asset installs a new worker,
     * which drops the old caches.
     */
    #[Route('/sw.js', name: 'app_service_worker', methods: ['GET'])]
    public function serviceWorker(): Response
    {
        $response = $this->render('app/sw.js.twig', [
            'version' => substr(hash('sha256', $this->renderView('app/offline.html.twig')), 0, 12),
        ]);
        $response->headers->set('Content-Type', 'text/javascript');
        // Browsers check for a new worker on every visit; never let a cache stand in the way
        $response->headers->set('Cache-Control', 'no-cache');

        return $response;
    }

    /**
     * The same for everyone, as the service worker keeps it: nothing about the visitor on it.
     */
    #[Route('/offline', name: 'app_offline', methods: ['GET'])]
    public function offline(): Response
    {
        return $this->render('app/offline.html.twig');
    }
}
