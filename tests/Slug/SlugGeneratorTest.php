<?php

namespace App\Tests\Slug;

use App\Slug\SlugGenerator;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\String\Slugger\AsciiSlugger;

class SlugGeneratorTest extends TestCase
{
    private SlugGenerator $generator;
    private DateTimeImmutable $date;

    protected function setUp(): void
    {
        $this->generator = new SlugGenerator(new AsciiSlugger());
        $this->date = new DateTimeImmutable('2027-11-20 10:00');
    }

    public static function names(): iterable
    {
        yield 'plain' => ['Weekend Ardennen', 'weekend-ardennen'];
        yield 'accents' => ['Café-avond in Zoë\'s tuin', 'cafe-avond-in-zoe-s-tuin'];
        yield 'punctuation and spaces' => ['  Klimmen!!  &  Abseilen?  ', 'klimmen-abseilen'];
        yield 'only symbols' => ['!!!', 'event'];
        yield 'empty' => ['', 'event'];
        yield 'only digits' => ['2027', 'event-2027'];
    }

    #[DataProvider('names')]
    public function testBaseFromName(string $name, string $expected): void
    {
        self::assertSame($expected, $this->generator->base($name));
    }

    public function testLongNameIsCutAtAWordBoundary(): void
    {
        $base = $this->generator->base(str_repeat('abseilen ', 20));

        self::assertLessThanOrEqual(80, strlen($base));
        self::assertStringEndsWith('abseilen', $base);
        self::assertTrue(SlugGenerator::isWellFormed($base));
    }

    public function testLongWordWithoutBoundaryIsCutHard(): void
    {
        self::assertSame(80, strlen($this->generator->base(str_repeat('a', 120))));
    }

    public function testAddsMoreOfTheDateUntilFree(): void
    {
        $candidates = $this->generator->candidates('abc', $this->date);
        $first = [];
        foreach ($candidates as $candidate) {
            $first[] = $candidate;
            if (count($first) === 7) {
                break;
            }
        }

        self::assertSame([
            'abc',
            'abc-2027',
            'abc-2027-11',
            'abc-2027-11-20',
            'abc-2027-11-20-2',
            'abc-2027-11-20-3',
            'abc-2027-11-20-4',
        ], $first);
    }

    public static function taken(): iterable
    {
        yield 'name free' => [[], 'abc'];
        yield 'name taken' => [['abc'], 'abc-2027'];
        yield 'year taken' => [['abc', 'abc-2027'], 'abc-2027-11'];
        yield 'month taken' => [['abc', 'abc-2027', 'abc-2027-11'], 'abc-2027-11-20'];
        yield 'day taken' => [['abc', 'abc-2027', 'abc-2027-11', 'abc-2027-11-20'], 'abc-2027-11-20-2'];
        yield 'counter taken' => [['abc', 'abc-2027', 'abc-2027-11', 'abc-2027-11-20', 'abc-2027-11-20-2'], 'abc-2027-11-20-3'];
        yield 'only the name taken, year free' => [['abc', 'abc-2027-11'], 'abc-2027'];
    }

    #[DataProvider('taken')]
    public function testGeneratesFirstFreeCandidate(array $taken, string $expected): void
    {
        $slug = $this->generator->generate('abc', $this->date, fn(string $slug) => !in_array($slug, $taken, true));

        self::assertSame($expected, $slug);
    }

    public function testReservedWordGetsTheYear(): void
    {
        $slug = $this->generator->generate('New', $this->date, fn(string $slug) => $slug !== 'new');

        self::assertSame('new-2027', $slug);
    }

    public static function wellFormed(): iterable
    {
        yield ['abc', true];
        yield ['abc-2027-11', true];
        yield ['a1', true];
        yield ['2027-abc', true];
        yield ['2027', false];
        yield ['123', false];
        yield ['', false];
        yield ['Abc', false];
        yield ['abc-', false];
        yield ['-abc', false];
        yield ['abc--def', false];
        yield ['abc_def', false];
        yield ['abc/def', false];
        yield ['café', false];
        yield [str_repeat('a', 100), true];
        yield [str_repeat('a', 101), false];
    }

    #[DataProvider('wellFormed')]
    public function testIsWellFormed(string $slug, bool $expected): void
    {
        self::assertSame($expected, SlugGenerator::isWellFormed($slug));
    }
}
