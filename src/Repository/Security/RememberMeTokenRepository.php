<?php

namespace App\Repository\Security;

use App\Entity\Security\RememberMeToken;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UlidType;

/**
 * @extends ServiceEntityRepository<RememberMeToken>
 */
class RememberMeTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RememberMeToken::class);
    }

    /**
     * The devices the member is logged in on, most recently used first.
     *
     * @return list<RememberMeToken>
     */
    public function activeFor(User $user, DateTimeImmutable $now = new DateTimeImmutable()): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.user = :user')
            ->andWhere('t.lastUsed >= :since')
            ->orderBy('t.lastUsed', \SortDirection::Descending)
            ->setParameter('user', $user->id, UlidType::NAME)
            ->setParameter('since', $now->modify(sprintf('-%d seconds', RememberMeToken::LIFETIME)))
            ->getQuery()
            ->getResult();
    }

    /**
     * Logs the member out on every device but the one with $keepSeries.
     */
    public function deleteForUser(User $user, ?string $keepSeries = null): int
    {
        $query = $this->createQueryBuilder('t')
            ->delete()
            ->where('t.user = :user')
            ->setParameter('user', $user->id, UlidType::NAME);
        if ($keepSeries !== null) {
            $query->andWhere('t.series != :keep')->setParameter('keep', $keepSeries);
        }

        return $query->getQuery()->execute();
    }

    public function deleteSeries(string $series, ?User $user = null): int
    {
        $query = $this->createQueryBuilder('t')
            ->delete()
            ->where('t.series = :series')
            ->setParameter('series', $series);
        if ($user !== null) {
            $query->andWhere('t.user = :user')->setParameter('user', $user->id, UlidType::NAME);
        }

        return $query->getQuery()->execute();
    }

    public function deleteExpired(DateTimeImmutable $now = new DateTimeImmutable()): int
    {
        return $this->createQueryBuilder('t')
            ->delete()
            ->where('t.lastUsed < :since')
            ->setParameter('since', $now->modify(sprintf('-%d seconds', RememberMeToken::LIFETIME)))
            ->getQuery()
            ->execute();
    }
}
