<?php

namespace App\Slug;

use DateTimeImmutable;
use Generator;
use Symfony\Component\String\Slugger\SluggerInterface;

/**
 * Turns an event name into a slug, adding as much of the date as it takes to be free:
 * "abc", "abc-2027", "abc-2027-11", "abc-2027-11-20", then a counter "abc-2027-11-20-2".
 */
readonly class SlugGenerator
{
    public const string PATTERN = '[a-z0-9]+(?:-[a-z0-9]+)*';
    public const int MAX_LENGTH = 100;

    /**
     * Leaves room for the date and counter within MAX_LENGTH.
     */
    private const int BASE_LENGTH = 80;

    public function __construct(
        private SluggerInterface $slugger,
    ) {}

    /**
     * Lowercase letters, digits and single hyphens, with at least one letter: an all-digit slug
     * would look like an event id.
     */
    public static function isWellFormed(string $slug): bool
    {
        return strlen($slug) <= self::MAX_LENGTH
            && preg_match('/^' . self::PATTERN . '$/', $slug) === 1
            && preg_match('/[a-z]/', $slug) === 1;
    }

    public function base(string $name): string
    {
        $base = $this->slugger->slug($name)->lower()->toString();
        if (strlen($base) > self::BASE_LENGTH) {
            $base = substr($base, 0, self::BASE_LENGTH);
            // Cut at a word boundary when that does not throw away too much
            $hyphen = strrpos($base, '-');
            if ($hyphen !== false && $hyphen > self::BASE_LENGTH / 2) {
                $base = substr($base, 0, $hyphen);
            }
            $base = rtrim($base, '-');
        }

        return match (true) {
            $base === '' => 'event',
            preg_match('/[a-z]/', $base) !== 1 => 'event-' . $base,
            default => $base,
        };
    }

    /**
     * @return Generator<string> endless, from the most to the least preferred
     */
    public function candidates(string $name, DateTimeImmutable $date): Generator
    {
        $base = $this->base($name);
        yield $base;
        yield $base . '-' . $date->format('Y');
        yield $base . '-' . $date->format('Y-m');
        $day = $base . '-' . $date->format('Y-m-d');
        yield $day;
        for ($counter = 2; ; $counter++) {
            yield $day . '-' . $counter;
        }
    }

    /**
     * @param callable(string): bool $isAvailable
     */
    public function generate(string $name, DateTimeImmutable $date, callable $isAvailable): string
    {
        foreach ($this->candidates($name, $date) as $candidate) {
            if ($isAvailable($candidate)) {
                return $candidate;
            }
        }

        throw new \LogicException('Unreachable: the candidates never run out');
    }
}
