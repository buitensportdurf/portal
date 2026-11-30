<?php

namespace App\Slug;

use Symfony\Component\Routing\RouterInterface;

/**
 * Words that are already a page or section under /event/ ("index", "calendar", ...), read from
 * the routes so a new page is reserved automatically.
 */
class ReservedSlugs
{
    private const string PREFIX = '/event/';

    /**
     * @var array<string, true>|null
     */
    private ?array $words = null;

    public function __construct(
        private readonly RouterInterface $router,
    ) {}

    public function contains(string $slug): bool
    {
        return isset($this->words()[$slug]);
    }

    /**
     * @return list<string>
     */
    public function all(): array
    {
        return array_keys($this->words());
    }

    /**
     * @return array<string, true>
     */
    private function words(): array
    {
        if ($this->words !== null) {
            return $this->words;
        }

        $this->words = [];
        foreach ($this->router->getRouteCollection() as $route) {
            $path = $route->getPath();
            if (!str_starts_with($path, self::PREFIX)) {
                continue;
            }
            $segment = explode('/', substr($path, strlen(self::PREFIX)))[0];
            if ($segment !== '' && !str_contains($segment, '{')) {
                $this->words[$segment] = true;
            }
        }

        return $this->words;
    }
}
