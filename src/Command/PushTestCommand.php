<?php

namespace App\Command;

use App\Push\PushMessage;
use App\Push\PushSender;
use App\Repository\Security\PushSubscriptionRepository;
use App\Repository\UserRepository;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Sends a test notification to every device of a member, whatever they turned on.
 */
#[AsCommand(name: 'app:push:test', description: 'Send a test push notification to the devices of a member')]
class PushTestCommand
{
    public function __construct(
        private readonly UserRepository             $users,
        private readonly PushSubscriptionRepository $subscriptions,
        private readonly PushSender                 $sender,
        private readonly UrlGeneratorInterface      $urls,
    ) {}

    public function __invoke(SymfonyStyle $io, #[Argument('Username')] string $username): int
    {
        if (!$this->sender->isEnabled()) {
            $io->error('Push notifications are off: set VAPID_PUBLIC_KEY and VAPID_PRIVATE_KEY.');

            return Command::FAILURE;
        }
        $user = $this->users->findOneBy(['username' => $username]);
        if ($user === null) {
            $io->error(sprintf('No member "%s".', $username));

            return Command::FAILURE;
        }
        $devices = $this->subscriptions->forUser($user);
        $this->sender->deliver($devices, new PushMessage(
            'Durf',
            'Test notification: push works on this device.',
            $this->urls->generate('event_event_index', [], UrlGeneratorInterface::ABSOLUTE_URL),
            'test',
        ));
        $left = count($this->subscriptions->forUser($user));
        $io->success(sprintf('Sent to %d device(s); %d still subscribed afterwards.', count($devices), $left));

        return Command::SUCCESS;
    }
}
