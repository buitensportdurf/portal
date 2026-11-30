<?php

namespace App\Command;

use App\Entity\Event\BaseEvent;
use App\Entity\Event\Event;
use App\Repository\Event\EventRepository;
use App\Repository\Event\RecurringEventRepository;
use App\Slug\SlugAssigner;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Gives every series and one-off event without a slug one. New ones get it when they are stored,
 * so this is for events from before slugs existed. Safe to run again: it runs on every deploy.
 */
#[AsCommand(name: 'app:events:assign-slugs', description: 'Give events and series without a slug one')]
class AssignEventSlugsCommand extends Command
{
    public function __construct(
        private readonly EventRepository          $events,
        private readonly RecurringEventRepository $series,
        private readonly SlugAssigner             $assigner,
        private readonly EntityManagerInterface   $em,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var list<BaseEvent> $missing */
        $missing = array_values(array_filter(
            [...$this->series->findBy(['slug' => null]), ...$this->events->findBy(['slug' => null, 'recurringEvent' => null])],
            SlugAssigner::needsSlug(...),
        ));
        // Series first: their link is the one shared week after week. Then events oldest first, so
        // when names repeat the later ones get the date, as new events do.
        usort($missing, fn(BaseEvent $a, BaseEvent $b) => [$a instanceof Event, $a->startDate, $a->id] <=> [$b instanceof Event, $b->startDate, $b->id]);

        foreach ($missing as $event) {
            $this->assigner->assign($event);
        }
        $this->em->flush();

        if ($missing === []) {
            $io->writeln('Every event has a slug.', OutputInterface::VERBOSITY_VERBOSE);
        } else {
            $io->success(sprintf('Assigned %d slugs.', count($missing)));
        }

        return Command::SUCCESS;
    }
}
