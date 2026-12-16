<?php

namespace App\Tests\Conscribo;

use App\Conscribo\MemberActivation;
use App\Conscribo\MemberDirectory;
use App\Entity\ActivationMethod;
use App\Entity\User;
use App\Service\CommissionMailer;
use App\Service\EmailFactory;
use App\Tests\RestoresKernelSideEffects;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

class MemberActivationTest extends KernelTestCase
{
    use RestoresKernelSideEffects;

    /** @var list<Email> */
    private array $sent = [];

    private function activation(FakeConscriboClient $client): MemberActivation
    {
        $mailer = new class($this->sent) implements MailerInterface {
            public function __construct(private array &$sent) {}

            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                $this->sent[] = $message;
            }
        };

        return new MemberActivation(
            new MemberDirectory($client, new MockClock('2026-12-06'), startField: 'startdatum_lid', endField: 'einddatum_lid'),
            $this->createStub(EntityManagerInterface::class),
            new ArrayAdapter(),
            new CommissionMailer($mailer, 'committee@example.com'),
            self::getContainer()->get(EmailFactory::class),
            new NullLogger(),
        );
    }

    private static function registration(string $email = 'lotte@example.com'): User
    {
        $user = new User();
        $user->username = 'lotte';
        $user->name = 'Lotte';
        $user->email = $email;
        $user->enabled = false;

        return $user;
    }

    public function testActivatesAMember(): void
    {
        $user = self::registration('Lotte@Example.com');

        self::assertTrue($this->activation(new FakeConscriboClient([FakeConscriboClient::member('lotte@example.com')]))->activateIfMember($user));

        self::assertTrue($user->enabled);
        self::assertSame(ActivationMethod::Conscribo, $user->activatedBy);
        self::assertNotNull($user->activatedAt);
        self::assertSame('c-lotte@example.com', $user->conscriboCode);
        self::assertCount(1, $this->sent);
        self::assertSame('committee@example.com', $this->sent[0]->getTo()[0]->getAddress());
    }

    public function testLeavesAFormerMemberForTheCommittee(): void
    {
        $user = self::registration();

        self::assertFalse($this->activation(new FakeConscriboClient([FakeConscriboClient::member('lotte@example.com', end: '2025-06-30')]))->activateIfMember($user));

        self::assertFalse($user->enabled);
        self::assertSame([], $this->sent);
    }

    public function testLeavesAnUnknownAddressForTheCommittee(): void
    {
        $user = self::registration();

        self::assertFalse($this->activation(new FakeConscriboClient([]))->activateIfMember($user));
        self::assertFalse($user->enabled);
    }

    public function testLeavesTheAccountWhenConscriboFails(): void
    {
        $user = self::registration();

        self::assertFalse($this->activation(new FakeConscriboClient(fails: true))->activateIfMember($user));
        self::assertFalse($user->enabled);
    }

    public function testDoesNothingWhileConscriboIsOff(): void
    {
        $client = new FakeConscriboClient([FakeConscriboClient::member('lotte@example.com')], enabled: false);

        self::assertFalse($this->activation($client)->activateIfMember(self::registration()));
        self::assertSame(0, $client->calls);
    }

    public function testLeavesGuestsAndSwitchedOffMembersAlone(): void
    {
        $client = new FakeConscriboClient([FakeConscriboClient::member('lotte@example.com')]);
        $guest = self::registration();
        $guest->guest = true;
        $ended = self::registration();
        $ended->membershipEndedAt = new DateTimeImmutable('2026-01-01');

        self::assertFalse($this->activation($client)->activateIfMember($guest));
        self::assertFalse($this->activation($client)->activateIfMember($ended));
        self::assertSame(0, $client->calls);
    }
}
