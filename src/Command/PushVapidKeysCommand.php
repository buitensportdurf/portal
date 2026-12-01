<?php

namespace App\Command;

use Minishlink\WebPush\VAPID;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Makes the key pair that signs push notifications. Once per environment: new keys make every
 * device subscribe again.
 */
#[AsCommand(name: 'app:push:vapid-keys', description: 'Make the VAPID keys for push notifications')]
class PushVapidKeysCommand
{
    public function __invoke(OutputInterface $output): int
    {
        $keys = VAPID::createVapidKeys();
        $output->writeln('# Put these in .env.local; keep the private key secret');
        $output->writeln('VAPID_PUBLIC_KEY=' . $keys['publicKey']);
        $output->writeln('VAPID_PRIVATE_KEY=' . $keys['privateKey']);

        return Command::SUCCESS;
    }
}
