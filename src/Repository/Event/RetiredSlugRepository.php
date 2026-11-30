<?php

namespace App\Repository\Event;

use App\Entity\Event\RetiredSlug;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RetiredSlug>
 *
 * @method RetiredSlug|null findOneBy(array $criteria, array $orderBy = null)
 */
class RetiredSlugRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RetiredSlug::class);
    }
}
