<?php

namespace App\Tests\Form\Event;

use App\Form\Event\SlugType;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\String\Slugger\AsciiSlugger;

#[AllowMockObjectsWithoutExpectations]
class SlugTypeTest extends TypeTestCase
{
    protected function getExtensions(): array
    {
        return [new PreloadedExtension([new SlugType(new AsciiSlugger())], [])];
    }

    public static function inputs(): iterable
    {
        yield 'already a slug' => ['weekend-ardennen', 'weekend-ardennen'];
        yield 'typed as a name' => ['Weekend Ardennen', 'weekend-ardennen'];
        yield 'accents and spaces' => ['  Café Zoë  ', 'cafe-zoe'];
        yield 'pasted with the path' => ['/event/weekend-ardennen/', 'event-weekend-ardennen'];
        yield 'empty' => ['', null];
        yield 'only symbols' => ['!!!', null];
    }

    #[DataProvider('inputs')]
    public function testMakesASlugOfWhatIsTyped(string $input, ?string $expected): void
    {
        $form = $this->factory->create(SlugType::class);

        $form->submit($input);

        self::assertTrue($form->isSynchronized());
        self::assertSame($expected, $form->getData());
    }

    public function testShowsTheCurrentSlug(): void
    {
        $form = $this->factory->create(SlugType::class, 'weekend-ardennen');

        self::assertSame('weekend-ardennen', $form->createView()->vars['value']);
    }

    public function testIsOptional(): void
    {
        self::assertFalse($this->factory->create(SlugType::class)->getConfig()->getOption('required'));
    }
}
