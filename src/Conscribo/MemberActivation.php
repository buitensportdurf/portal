<?php

namespace App\Conscribo;

use App\Entity\ActivationMethod;
use App\Entity\User;
use App\Service\CommissionMailer;
use App\Service\EmailFactory;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Activates a new account straight away when its (confirmed) email address belongs to a member
 * in Conscribo, so the committee only has to look at the others. Anything uncertain, Conscribo
 * being unreachable included, leaves the account for the committee as before.
 */
readonly class MemberActivation
{
    public function __construct(
        private MemberDirectory        $directory,
        private EntityManagerInterface $em,
        private CacheInterface         $cache,
        private CommissionMailer       $commissionMailer,
        private EmailFactory           $emailFactory,
        private LoggerInterface        $logger,
    ) {}

    public function isEnabled(): bool
    {
        return $this->directory->isEnabled();
    }

    /**
     * Only call this once the person has shown they own the email address: anyone can register
     * with someone else's.
     *
     * @return bool whether the account is now active
     */
    public function activateIfMember(User $user): bool
    {
        if (!$this->isEnabled() || $user->enabled || $user->guest || ($user->email === null && $user->conscriboCode === null) || $user->membershipEndedAt !== null) {
            return false;
        }

        try {
            $membership = $this->directory->membershipFor($user);
        } catch (ConscriboException $e) {
            $this->logger->warning('Conscribo check for a new account failed: {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return false;
        }
        if ($membership->status !== MemberStatus::Member) {
            return false;
        }

        $user->activate(ActivationMethod::Conscribo);
        $user->conscriboCode ??= $membership->code;
        $this->em->flush();
        $this->cache->delete('pending_activation_count');
        $this->commissionMailer->send($this->emailFactory->memberActivatedNotification($user));

        return true;
    }
}
