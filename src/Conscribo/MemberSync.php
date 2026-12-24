<?php

namespace App\Conscribo;

use App\Entity\ActivationMethod;
use App\Entity\User;
use App\Repository\Security\RememberMeTokenRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Keeps portal accounts in line with Durf's administration in Conscribo, once a night:
 *
 * - a member account whose membership ended (or whose address is no longer there) becomes a guest
 *   account (User::endMembership), and is logged out on every device;
 * - such a former member's account becomes a member account again when they rejoin;
 * - a confirmed registration still waiting for the committee is activated once its address
 *   belongs to a member.
 *
 * Switching off only happens with CONSCRIBO_SWITCH_OFF on. Until then the accounts it would switch
 * off are only listed (notMembers), so the administration in Conscribo can be checked first.
 *
 * Other guests are left alone, and so are accounts marked exempt. People who manage accounts are only
 * reported, so a mistake in Conscribo cannot lock out those who would fix it. When more accounts
 * would be switched off at once than MAX_SHARE allows, nobody is: that smells like a wrong setting.
 */
readonly class MemberSync
{
    public const float MAX_SHARE = 0.1;
    public const int ALWAYS_ALLOWED = 5;

    public function __construct(
        private MemberDirectory           $directory,
        private UserRepository            $users,
        private RememberMeTokenRepository $tokens,
        private EntityManagerInterface    $em,
        private RoleHierarchyInterface    $roleHierarchy,
        private CacheInterface            $cache,
        private ClockInterface            $clock,
        #[Autowire(env: 'bool:CONSCRIBO_SWITCH_OFF')]
        private bool                      $switchOff = false,
    ) {}

    /**
     * @throws ConscriboException when Conscribo cannot be read; nothing is changed then
     */
    public function sync(bool $dryRun = false, bool $force = false): MemberSyncReport
    {
        $members = $this->directory->all();
        if (!$members->hasMembers()) {
            throw new ConscriboException('Conscribo lists no members at all; check the membership group and field settings.');
        }

        $report = new MemberSyncReport($dryRun, $members, $this->switchOff);
        $report->accounts = $this->users->findForMemberCheck();
        foreach ($report->accounts as $user) {
            $membership = $members->find($user);
            $checkable = $user->conscriboCode !== null || MemberDirectory::normalize((string) $user->email) !== '';
            $status = $checkable ? ($membership?->status ?? MemberStatus::Unknown) : null;
            // Linked by address to exactly one person: remember who, so a later address change does not matter
            if ($user->conscriboCode === null && $membership?->code !== null) {
                $report->linked[] = ['user' => $user, 'code' => $membership->code];
            }

            if ($user->isFormerMember()) {
                if ($status === MemberStatus::Member) {
                    $report->switchedOn[] = $user;
                }
            } elseif ($user->enabled) {
                if ($user->membershipCheckExempt) {
                    continue;
                }
                $report->checked++;
                if ($status === null) {
                    $report->noEmail[] = $user;
                } elseif ($status !== MemberStatus::Member) {
                    if (!$this->switchOff) {
                        $report->notMembers[] = $user;
                    } elseif ($this->managesAccounts($user)) {
                        $report->keptManagers[] = $user;
                    } else {
                        $report->switchedOff[] = $user;
                    }
                }
            } elseif ($status === MemberStatus::Member && ($user->emailConfirmedAt !== null || $user->conscriboCode !== null)) {
                // A confirmed address, or an admin linked the account to the relation
                $report->activated[] = $user;
            }
        }

        $limit = max(self::ALWAYS_ALLOWED, (int) floor($report->checked * self::MAX_SHARE));
        if (count($report->switchedOff) > $limit && !$force) {
            $report->blocked = $report->switchedOff;
            $report->switchedOff = [];
        }

        if (!$dryRun) {
            $this->apply($report);
        }

        return $report;
    }

    private function apply(MemberSyncReport $report): void
    {
        $now = $this->clock->now();
        foreach ($report->linked as ['user' => $user, 'code' => $code]) {
            $user->conscriboCode = $code;
        }
        foreach ($report->switchedOff as $user) {
            $user->endMembership($now);
        }
        foreach ([...$report->switchedOn, ...$report->activated] as $user) {
            $user->activate(ActivationMethod::Sync, $now);
        }
        $this->em->flush();

        // Without its login token, a device's session ends on its next request (LoggedOutDeviceListener)
        foreach ($report->switchedOff as $user) {
            $this->tokens->deleteForUser($user);
        }
        if ($report->activated !== []) {
            $this->cache->delete('pending_activation_count');
        }
    }

    private function managesAccounts(User $user): bool
    {
        return in_array('ROLE_ADMIN_USER', $this->roleHierarchy->getReachableRoleNames($user->getRoles()), true);
    }
}
