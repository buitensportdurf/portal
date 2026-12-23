<?php

namespace App\Repository\Event;

use App\Entity\Event\Event;
use App\Entity\Event\EventSubscription;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<EventSubscription>
 *
 * @method EventSubscription|null find($id, $lockMode = null, $lockVersion = null)
 * @method EventSubscription|null findOneBy(array $criteria, array $orderBy = null)
 * @method EventSubscription[]    findAll()
 * @method EventSubscription[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class EventSubscriptionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EventSubscription::class);
    }

    /**
     * The most recent event each of these people signed up for that has taken place and was not
     * cancelled, keyed by user id.
     *
     * @param list<User> $users
     * @return array<string, Event>
     */
    public function lastEventPerUser(array $users, DateTimeImmutable $now = new DateTimeImmutable()): array
    {
        if ($users === []) {
            return [];
        }
        $subscriptions = $this->createQueryBuilder('s')
            ->addSelect('e')
            ->join('s.event', 'e')
            ->where('s.createdUser IN (:users)')
            ->andWhere('e.startDate <= :now')
            ->andWhere('e.cancelledAt IS NULL')
            ->orderBy('e.startDate', 'DESC')
            ->setParameter('users', array_map(fn(User $user) => $user->id->toBinary(), $users))
            ->setParameter('now', $now, 'datetime_immutable')
            ->getQuery()
            ->getResult();

        $last = [];
        foreach ($subscriptions as $subscription) {
            $last[(string) $subscription->createdUser->id] ??= $subscription->event;
        }

        return $last;
    }

    public function save(EventSubscription $eventSubscription): void
    {
        $this->getEntityManager()->persist($eventSubscription);
        $this->getEntityManager()->flush();
    }

    public function delete(EventSubscription $subscription): void
    {
        $this->getEntityManager()->remove($subscription);
        $this->getEntityManager()->flush();
    }
}
