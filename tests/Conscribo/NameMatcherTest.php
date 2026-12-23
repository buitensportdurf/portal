<?php

namespace App\Tests\Conscribo;

use App\Conscribo\NameMatch;
use App\Conscribo\NameMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NameMatcherTest extends TestCase
{
    public static function names(): iterable
    {
        yield 'same' => ['Lotte Lid', 'Lotte Lid', NameMatch::Same];
        yield 'case, accents and order' => ['Élise van der Berg', 'berg, elise', NameMatch::Same];
        yield 'particles left out' => ['Jan de Vries', 'Jan Vries', NameMatch::Same];
        yield 'middle name' => ['Anna Bakker', 'Anna Maria Bakker', NameMatch::Contained];
        yield 'typo' => ['Jeanet Jansen', 'Jeannet Jansen', NameMatch::Close];
        yield 'initial' => ['J. Jansen', 'Jeanet Jansen', NameMatch::Close];
        yield 'other surname' => ['Jeanet Jansen', 'Jeanet Pietersen', null];
        yield 'a first name alone means nothing' => ['Jeanet', 'Jeanet Jansen', null];
        yield 'short words must be exact' => ['Bo Lee', 'Bo Lea', null];
        yield 'empty' => ['', 'Lotte Lid', null];
    }

    #[DataProvider('names')]
    public function testCompares(string $a, string $b, ?NameMatch $expected): void
    {
        self::assertSame($expected, NameMatcher::compare($a, $b));
        self::assertSame($expected, NameMatcher::compare($b, $a));
    }
}
