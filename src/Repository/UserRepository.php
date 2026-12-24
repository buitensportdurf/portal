<?php

namespace App\Repository;

use App\Entity\User;
use DateTime;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Security\User\UserLoaderInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @method User|null find($id, $lockMode = null, $lockVersion = null)
 * @method User|null findOneBy(array $criteria, array $orderBy = null)
 * @method User[]    findAll()
 * @method User[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface, UserLoaderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Straight to the database, so a request that only reads does not save whatever else it changed.
     */
    public function markActive(User $user, DateTimeImmutable $day): void
    {
        $this->createQueryBuilder('u')
            ->update()
            ->set('u.lastActiveOn', ':day')
            ->where('u.id = :id')
            ->setParameter('day', $day, 'date_immutable')
            ->setParameter('id', $user->id, 'ulid')
            ->getQuery()
            ->execute();
    }

    /**
     * Log in with a username or an email address. Usernames win: new usernames cannot contain an
     * "@", so no username can shadow someone else's email, and two matches can never collide.
     */
    public function loadUserByIdentifier(string $identifier): ?User
    {
        return $this->findOneBy(['username' => $identifier]) ?? $this->findOneBy(['email' => $identifier]);
    }

    public function add(User $entity): void
    {
        $this->getEntityManager()->persist($entity);
        $this->getEntityManager()->flush();
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', \get_class($user)));
        }

        $user->password = $newHashedPassword;
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    /**
     * Registrations waiting for the committee.
     */
    public function findDisabled(): array
    {
        return $this->findBy(['enabled' => false, 'membershipEndedAt' => null]);
    }

    public function countDisabled(): int
    {
        return $this->count(['enabled' => false, 'membershipEndedAt' => null]);
    }

    /**
     * Member accounts and pending registrations, plus former members (who are guests now).
     *
     * @return list<User>
     */
    public function findForMemberCheck(): array
    {
        return $this->createQueryBuilder('u')
            ->where('u.guest = false OR u.membershipEndedAt IS NOT NULL')
            ->getQuery()
            ->getResult();
    }

    public function findByEmail(string $email): ?User
    {
        return $this->findOneBy(['email' => $email]);
    }
}
