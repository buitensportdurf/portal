<?php

namespace App\Conscribo;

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
 * - a member account whose membership ended (or whose address is no longer there) is switched off,
 *   and logged out on every device;
 * - an account switched off that way is switched back on when the person is a member again;
 * - a confirmed registration still waiting for the committee is activated once its address
 *   belongs to a member.
 *
 * Switching off only happens with CONSCRIBO_SWITCH_OFF on. Until then the accounts it would switch
 * off are only listed (notMembers), so the membership dates in Conscribo can be checked first.
 *
 * Guests are left alone, and so are accounts marked exempt. People who manage accounts are only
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
        $memberships = $this->directory->allMemberships();
        $statuses = array_map(fn(Membership $m) => $m->status, $memberships);
        if (!in_array(MemberStatus::Member, $statuses, true)) {
            throw new ConscriboException('Conscribo lists no members at all; check the membership field settings.');
        }

        $report = new MemberSyncReport($dryRun, $memberships, $this->switchOff);
        foreach ($this->users->findBy(['guest' => false]) as $user) {
            $email = MemberDirectory::normalize((string) $user->email);
            $status = $email === '' ? null : ($statuses[$email] ?? MemberStatus::Unknown);

            if ($user->enabled) {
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
            } elseif ($status === MemberStatus::Member && $user->membershipEndedAt !== null) {
                $report->switchedOn[] = $user;
            } elseif ($status === MemberStatus::Member && $user->emailConfirmedAt !== null) {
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
        foreach ($report->switchedOff as $user) {
            $user->enabled = false;
            $user->membershipEndedAt = $now;
        }
        foreach ([...$report->switchedOn, ...$report->activated] as $user) {
            $user->enabled = true;
            $user->membershipEndedAt = null;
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
