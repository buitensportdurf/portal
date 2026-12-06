<?php

namespace App\Tests\Service;

use App\Entity\Event\Event;
use App\Entity\Language;
use App\Entity\User;
use App\Service\EmailFactory;
use App\Tests\RestoresKernelSideEffects;
use DateTimeImmutable;
use Symfony\Bridge\Twig\Mime\BodyRenderer;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * Renders the emails for real, to check what trans_html makes of the texts with markup: the
 * tags become HTML, and names and addresses are escaped once.
 */
class EmailRenderingTest extends KernelTestCase
{
    use RestoresKernelSideEffects;

    private const string NASTY = 'Tom & Jerry <b>';
    private const string ESCAPED = 'Tom &amp; Jerry &lt;b&gt;';

    private function render(TemplatedEmail $email): string
    {
        $container = self::getContainer();
        new BodyRenderer($container->get(Environment::class))->render($email);

        return $email->getHtmlBody();
    }

    private function factory(): EmailFactory
    {
        return self::getContainer()->get(EmailFactory::class);
    }

    private function user(): User
    {
        $user = new User();
        $user->username = self::NASTY;
        $user->name = self::NASTY;
        $user->email = 'tom@example.com';
        $user->locale = Language::Nl;

        return $user;
    }

    private function event(): Event
    {
        $event = new Event();
        $event->name = self::NASTY;
        $event->slug = 'tom-jerry';
        $event->location = 'Ardennen';
        $event->startDate = new DateTimeImmutable('2027-06-01 10:00');
        $event->endDate = new DateTimeImmutable('2027-06-01 12:00');

        return $event;
    }

    private static function assertEscapedOnce(string $html): void
    {
        self::assertStringContainsString('<strong>' . self::ESCAPED . '</strong>', $html);
        self::assertStringNotContainsString('&amp;amp;', $html, 'escaped twice');
        self::assertStringNotContainsString('&lt;strong&gt;', $html, 'markup shown as text');
        self::assertStringNotContainsString('<b>', $html, 'name not escaped');
    }

    public function testFooterHasALineBreak(): void
    {
        $html = $this->render($this->factory()->signupEmail($this->user()));

        self::assertStringContainsString('Groeten,<br>Het team van het Durf-portaal', $html);
        self::assertEscapedOnce($html);
    }

    public function testLinkInTheText(): void
    {
        $html = $this->render($this->factory()->accountExists($this->user()));

        self::assertMatchesRegularExpression('#Wachtwoord vergeten\? <a href="http[^"]+/reset-password" style="color: \#32373c;">Stel het hier opnieuw in</a>\.#', $html);
        self::assertEscapedOnce($html);
    }

    public function testButtonFallbackLink(): void
    {
        $html = $this->render($this->factory()->eventGuestSignupEmail($this->user(), $this->event(), 'https://portal.example/login/link?a=1&b=2'));

        self::assertStringContainsString(
            'Kopieer deze link: <a href="https://portal.example/login/link?a=1&amp;b=2" style="color: #6c757d; word-break: break-all;">https://portal.example/login/link?a=1&amp;b=2</a>',
            $html,
        );
        self::assertEscapedOnce($html);
    }

    public function testCancelledEventWithDate(): void
    {
        $html = $this->render($this->factory()->eventCancelled($this->user(), $this->event()));

        self::assertStringContainsString('Helaas is <strong>' . self::ESCAPED . '</strong> op', $html);
        self::assertEscapedOnce($html);
    }

    public function testNewUserNotification(): void
    {
        $html = $this->render($this->factory()->newUserNotification($this->user()));

        self::assertStringContainsString('<strong>tom@example.com</strong>', $html);
        self::assertEscapedOnce($html);
    }

    public function testSignupConfirmHasTheLink(): void
    {
        $html = $this->render($this->factory()->signupConfirmEmail($this->user(), 'https://portal.example/register/confirm?user=1&_hash=x'));

        self::assertStringContainsString('href="https://portal.example/register/confirm?user=1&amp;_hash=x"', $html);
        self::assertEscapedOnce($html);
    }

    public function testMemberActivatedNotification(): void
    {
        $html = $this->render($this->factory()->memberActivatedNotification($this->user()));

        self::assertStringContainsString('<strong>tom@example.com</strong>', $html);
        self::assertEscapedOnce($html);
    }

    public function testMemberSyncReportListsThePeople(): void
    {
        $report = new \App\Conscribo\MemberSyncReport(false);
        $report->switchedOff = [$this->user()];

        $html = $this->render($this->factory()->memberSyncReport($report));

        self::assertStringContainsString('tom@example.com', $html);
        self::assertEscapedOnce($html);
    }
}
