<?php

namespace App\Tests\Twig;

use App\Tests\RestoresKernelSideEffects;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * The texts with markup in the templates go through trans_html: their tags become HTML, the rest is
 * escaped. These are the ones not covered by EmailRenderingTest.
 */
class TransHtmlTest extends KernelTestCase
{
    use RestoresKernelSideEffects;

    private function render(string $template, array $context = []): string
    {
        $twig = self::getContainer()->get(Environment::class);

        return $twig->createTemplate("{% trans_default_domain 'messages' %}" . $template)->render($context);
    }

    public function testStrikethroughWithClass(): void
    {
        $html = $this->render(
            "{{ 'recalculated, e.g. <s>{old}</s> → {new}'|trans_html({s: {tag: 's', attr: {class: 'text-muted'}}}, {old: old, new: new}, locale: 'nl') }}",
            ['old' => 'ma 1 jun, 19:00 <i>', 'new' => 'ma 1 jun, 20:00'],
        );

        self::assertSame('herberekend, bijv. <s class="text-muted">ma 1 jun, 19:00 &lt;i&gt;</s> → ma 1 jun, 20:00', $html);
    }

    public function testTwoLinks(): void
    {
        $html = $this->render("{{ '<register>Register</register> or <login>login</login> to subscribe to events.'|trans_html({register: {tag: 'a', attr: {href: '/register'}}, login: {tag: 'a', attr: {href: '/login'}}}, locale: 'nl') }}");

        self::assertSame('<a href="/register">Registreer</a> of <a href="/login">log in</a> om je aan te melden voor activiteiten.', $html);
    }

    public function testGlobalTags(): void
    {
        $html = $this->render("{{ 'You are subscribed to <strong>{event}</strong>.'|trans_html(html_tags, {event: 'A & B'}, locale: 'en') }}");

        self::assertSame('You are subscribed to <strong>A &amp; B</strong>.', $html);
    }
}
