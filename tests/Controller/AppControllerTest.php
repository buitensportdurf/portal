<?php

namespace App\Tests\Controller;

use App\Tests\RestoresKernelSideEffects;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class AppControllerTest extends KernelTestCase
{
    use RestoresKernelSideEffects;

    private function get(string $path): Response
    {
        return self::bootKernel()->handle(Request::create($path));
    }

    public function testManifestMakesTheSiteInstallable(): void
    {
        $response = $this->get('/manifest.webmanifest');
        $manifest = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/manifest+json', $response->headers->get('Content-Type'));
        self::assertSame('standalone', $manifest['display']);
        self::assertSame('Durf', $manifest['short_name']);
        // Chrome needs a 192 and a 512 pixel icon; Android also wants a maskable one
        self::assertEqualsCanonicalizing(['192x192 any', '512x512 any', '512x512 maskable'], array_map(fn(array $icon) => $icon['sizes'] . ' ' . $icon['purpose'], $manifest['icons']));
        foreach ($manifest['icons'] as $icon) {
            self::assertSame(200, $this->get($icon['src'])->getStatusCode(), $icon['src']);
        }
    }

    public function testServiceWorkerIsNeverCached(): void
    {
        $response = $this->get('/sw.js');

        self::assertSame(200, $response->getStatusCode());
        self::assertStringStartsWith('text/javascript', $response->headers->get('Content-Type'));
        self::assertStringContainsString('no-cache', $response->headers->get('Cache-Control'));
        self::assertMatchesRegularExpression("/const CACHE = 'durf-[0-9a-f]{12}';/", $response->getContent());
    }

    public function testOfflinePageKnowsNothingAboutTheVisitor(): void
    {
        $response = $this->get('/offline');

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('/assets/', $response->getContent());
        self::assertFalse($response->headers->has('Set-Cookie'), 'The offline page starts no session');
    }
}
