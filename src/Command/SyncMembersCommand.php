<?php

namespace App\Command;

use App\Conscribo\ConscriboException;
use App\Conscribo\MemberDirectory;
use App\Conscribo\Membership;
use App\Conscribo\MemberSync;
use App\Conscribo\MemberSyncReport;
use App\Entity\User;
use App\Service\CommissionMailer;
use App\Service\EmailFactory;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Runs nightly from cron; does nothing while Conscribo is not set up. See MemberSync.
 */
#[AsCommand(name: 'app:members:sync', description: 'Make accounts guests or members again following the membership in Conscribo')]
class SyncMembersCommand extends Command
{
    public function __construct(
        private readonly MemberSync       $sync,
        private readonly MemberDirectory  $directory,
        private readonly CommissionMailer $commissionMailer,
        private readonly EmailFactory     $emailFactory,
        private readonly LoggerInterface  $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only show what would change')
            ->addOption('force', null, InputOption::VALUE_NONE, sprintf(
                'Make accounts guests even when that is more than %d%% of them at once',
                MemberSync::MAX_SHARE * 100,
            ))
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!$this->directory->isEnabled()) {
            $io->writeln('Conscribo is not set up (CONSCRIBO_ACCOUNT); nothing to do.', OutputInterface::VERBOSITY_VERBOSE);
            return Command::SUCCESS;
        }

        $dryRun = (bool) $input->getOption('dry-run');
        try {
            $report = $this->sync->sync($dryRun, (bool) $input->getOption('force'));
        } catch (ConscriboException $e) {
            $this->logger->error('Membership sync failed, nothing changed: {message}', ['message' => $e->getMessage(), 'exception' => $e]);
            $io->error('Nothing changed: ' . $e->getMessage());
            return Command::FAILURE;
        }

        $this->print($io, $report);
        if (!$dryRun && $report->hasNews()) {
            $this->commissionMailer->send($this->emailFactory->memberSyncReport($report));
        }

        return Command::SUCCESS;
    }

    private function print(SymfonyStyle $io, MemberSyncReport $report): void
    {
        $io->writeln(sprintf('%sChecked %d active member accounts.', $report->dryRun ? '[dry run] ' : '', $report->checked));
        foreach ([
            'Made guests (membership ended)' => $report->switchedOff,
            'NOT made guests: too many at once, check the settings or use --force' => $report->blocked,
            'Not a member, kept on because they manage accounts' => $report->keptManagers,
            'Not a member, left alone (CONSCRIBO_SWITCH_OFF is off)' => $report->notMembers,
            'Member account again (member again)' => $report->switchedOn,
            'Activated (confirmed registration of a member)' => $report->activated,
            'No email address, not checked' => $report->noEmail,
            'Linked to their Conscribo relation number' => array_column($report->linked, 'user'),
        ] as $label => $users) {
            if ($users !== []) {
                $io->section(sprintf('%s: %d', $label, count($users)));
                $io->listing(array_map(fn(User $user) => sprintf('%s (%s, %s): %s', $user->name, $user->username, $user->email ?? '-', $this->describe($report->membershipOf($user))), $users));
            }
        }
    }

    private function describe(?Membership $membership): string
    {
        if ($membership === null) {
            return 'not in Conscribo';
        }

        return sprintf(
            'relation %s, %sstart %s, end %s',
            $membership->code ?? '?',
            $membership->inGroup === false ? 'not in the members\' group, ' : '',
            $membership->start ?? '-',
            $membership->end ?? '-',
        );
    }
}
