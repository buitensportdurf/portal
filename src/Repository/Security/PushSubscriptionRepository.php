<?php

namespace App\Repository\Security;

use App\Entity\Security\PushSubscription;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UlidType;

/**
 * @extends ServiceEntityRepository<PushSubscription>
 */
class PushSubscriptionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PushSubscription::class);
    }

    public function findByEndpoint(string $endpoint): ?PushSubscription
    {
        return $this->findOneBy(['endpointHash' => PushSubscription::hash($endpoint)]);
    }

    /**
     * @return list<PushSubscription>
     */
    public function forUser(User $user): array
    {
        return $this->findBy(['user' => $user]);
    }

    /**
     * Push services say when a subscription is gone (uninstalled app, revoked permission).
     *
     * @param list<string> $endpoints
     */
    public function deleteEndpoints(array $endpoints): int
    {
        if ($endpoints === []) {
            return 0;
        }

        return $this->createQueryBuilder('s')
            ->delete()
            ->where('s.endpointHash IN (:hashes)')
            ->setParameter('hashes', array_map(PushSubscription::hash(...), $endpoints))
            ->getQuery()
            ->execute();
    }

    /**
     * Moves the subscriptions of a device to its new login, for when a password change replaces it.
     */
    public function moveDevice(string $fromSeries, string $toSeries): void
    {
        $this->getEntityManager()->createQuery(
            'UPDATE ' . PushSubscription::class . ' s SET s.device = :to WHERE s.device = :from',
        )->execute(['from' => $fromSeries, 'to' => $toSeries]);
    }

    public function deleteForUser(User $user, ?string $endpoint = null): int
    {
        $query = $this->createQueryBuilder('s')
            ->delete()
            ->where('s.user = :user')
            ->setParameter('user', $user->id, UlidType::NAME);
        if ($endpoint !== null) {
            $query->andWhere('s.endpointHash = :hash')->setParameter('hash', PushSubscription::hash($endpoint));
        }

        return $query->getQuery()->execute();
    }
}
