<?php

namespace App\Conscribo;

use Transliterator;

/**
 * Compares names roughly, to suggest who an account might be in Conscribo when its email address
 * is not there: accents, case, word order and Dutch particles ("van der") do not matter, and
 * a small typo or an initial instead of a first name is allowed. Only a suggestion: two people
 * can share a name.
 */
final class NameMatcher
{
    private const array PARTICLES = ['van', 'de', 'der', 'den', 'het', 'ten', 'ter', 'te', 'von', 'la', 'le', 'el', 't', 's', 'v', 'd'];

    private static ?Transliterator $ascii = null;

    /**
     * How alike two names are, best first; null when they are not.
     */
    public static function compare(string $a, string $b): ?NameMatch
    {
        $a = self::words($a);
        $b = self::words($b);
        if ($a === [] || $b === []) {
            return null;
        }
        if ($a === $b) {
            return NameMatch::Same;
        }
        [$short, $long] = count($a) <= count($b) ? [$a, $b] : [$b, $a];
        // One word ("Jeanet") fits too many people to mean anything
        if (count($short) < 2) {
            return null;
        }
        if (array_diff($short, $long) === []) {
            return NameMatch::Contained;
        }
        $fits = array_filter($short, fn(string $word) => array_any($long, fn(string $other) => self::near($word, $other)));

        return count($fits) === count($short) ? NameMatch::Close : null;
    }

    /**
     * @return list<string> lower case without accents, particles left out, sorted
     */
    public static function words(string $name): array
    {
        self::$ascii ??= Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
        $words = preg_split('/[^a-z0-9]+/', (string) self::$ascii->transliterate($name), -1, PREG_SPLIT_NO_EMPTY);
        $words = array_values(array_diff($words, self::PARTICLES));
        sort($words);

        return $words;
    }

    private static function near(string $a, string $b): bool
    {
        if ($a === $b) {
            return true;
        }
        // An initial: "J" for "Jeanet"
        if (min(strlen($a), strlen($b)) === 1) {
            return $a[0] === $b[0];
        }
        if (min(strlen($a), strlen($b)) < 4) {
            return false;
        }

        return levenshtein($a, $b) <= (max(strlen($a), strlen($b)) >= 8 ? 2 : 1);
    }
}
