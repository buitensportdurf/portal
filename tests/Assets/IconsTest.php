<?php

namespace App\Tests\Assets;

use App\Controller\Event\EventView;
use PHPUnit\Framework\TestCase;

/**
 * Production never asks Iconify for an icon (and hides one it doesn't have), so every icon the
 * templates use must be in assets/icons. Add a missing one with `bin/console ux:icons:import`.
 */
class IconsTest extends TestCase
{
    private const string ICONS_DIR = __DIR__ . '/../../assets/icons';

    /**
     * @return list<string>
     */
    private static function usedIcons(): array
    {
        $icons = array_map(fn(EventView $view) => $view->icon(), EventView::cases());
        $templates = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../templates', \FilesystemIterator::SKIP_DOTS));
        foreach ($templates as $template) {
            preg_match_all("/ux_icon\\('([^']+)'/", file_get_contents($template->getPathname()), $matches);
            array_push($icons, ...$matches[1]);
        }

        return array_values(array_unique($icons));
    }

    public function testEveryIconIsStoredLocally(): void
    {
        $missing = array_filter(self::usedIcons(), fn(string $icon) => !is_file(self::ICONS_DIR . '/' . str_replace(':', '/', $icon) . '.svg'));

        self::assertSame([], array_values($missing));
    }

    public function testTemplatesUseIcons(): void
    {
        self::assertGreaterThan(20, count(self::usedIcons()));
    }
}
