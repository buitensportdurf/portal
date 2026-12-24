<?php

namespace App\Controller;

use App\Conscribo\ConscriboException;
use App\Conscribo\MemberDirectory;
use App\Conscribo\MemberSync;
use App\Entity\ActivationMethod;
use App\Entity\Event\EventSubscription;
use App\Entity\User;
use App\Repository\Event\EventSubscriptionRepository;
use App\Repository\Security\RememberMeTokenRepository;
use App\Repository\UserRepository;
use App\Service\EmailFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Cache\CacheInterface;

use function Symfony\Component\Translation\t;

#[Route('/admin2/user', name: 'admin2_user')]
#[IsGranted('ROLE_ADMIN_USER')]
class UserAdmin2Controller extends AbstractController
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly CacheInterface $cache,
        private readonly EmailFactory   $emailFactory,
        private readonly MemberDirectory $directory,
        private readonly MemberSync      $memberSync,
    ) {}

    /**
     * Pending registrations, and the active accounts that are not a member according to Conscribo
     * (asked live, as a dry run of the nightly check, so it changes nothing).
     */
    #[Route('/index', name: '_index')]
    public function index(EventSubscriptionRepository $subscriptions): Response
    {
        $report = $conscriboError = null;
        if ($this->directory->isEnabled()) {
            try {
                $report = $this->memberSync->sync(dryRun: true);
            } catch (ConscriboException $e) {
                $conscriboError = $e->getMessage();
            }
        }

        return $this->render('admin/user/index.html.twig', [
            'users' => $this->userRepository->findDisabled(),
            'report' => $report,
            // When they last took part, to tell former members from members with another address
            'last_events' => $report === null ? [] : $subscriptions->lastEventPerUser([
                ...$report->notMembers, ...$report->switchedOff, ...$report->blocked, ...$report->keptManagers,
            ]),
            'conscribo_error' => $conscriboError,
        ]);
    }

    #[Route('/{id}/enable', name: '_enable', methods: ['POST'])]
    #[IsCsrfTokenValid('user-enable')]
    public function enable(User $user, MailerInterface $mailer): Response
    {
        $user->activate(ActivationMethod::Committee);
        $this->userRepository->add($user);
        $this->cache->delete('pending_activation_count');
        $mailer->send($this->emailFactory->userEnabled($user));
        $this->addFlash('success', t('{name} is now enabled', ['name' => $user->name]));

        return $this->redirectToRoute('admin2_user_index');
    }

    /**
     * Makes the account of someone who is no longer a member a guest account (User::endMembership),
     * without emailing them, and logs out their devices. Logging in again tells them why.
     */
    #[Route('/{id}/deactivate', name: '_deactivate', methods: ['POST'])]
    #[IsCsrfTokenValid('user-deactivate')]
    public function deactivate(User $user, RememberMeTokenRepository $tokens): Response
    {
        if ($user === $this->getUser()) {
            $this->addFlash('error', t('You cannot make your own account a guest'));
            return $this->redirectToRoute('admin2_user_index');
        }
        if ($user->enabled && !$user->guest) {
            $user->endMembership();
            $this->userRepository->add($user);
            // Without its login token, a device's session ends on its next request (LoggedOutDeviceListener)
            $tokens->deleteForUser($user);
        }
        $this->addFlash('success', t('{name} is now a guest', ['name' => $user->name]));

        return $this->redirectToRoute('admin2_user_index');
    }

    /**
     * Turns down a pending registration. A former guest keeps their subscriptions as a guest
     * again; anyone else is deleted.
     */
    #[Route('/{id}/reject', name: '_reject', methods: ['POST'])]
    #[IsCsrfTokenValid('user-reject')]
    public function reject(User $user, EntityManagerInterface $em): Response
    {
        if ($user->enabled) {
            $this->addFlash('error', t('{name} is already active', ['name' => $user->name]));
            return $this->redirectToRoute('admin2_user_index');
        }

        if ($em->getRepository(EventSubscription::class)->count(['createdUser' => $user]) > 0) {
            $user->guest = true;
            $user->enabled = true;
            $user->password = '!guest';
            $this->addFlash('success', t('Rejected {name}; they keep their event subscriptions as a guest', ['name' => $user->name]));
        } else {
            $em->remove($user);
            $this->addFlash('success', t('Rejected and removed the registration of {name}', ['name' => $user->name]));
        }
        $em->flush();
        $this->cache->delete('pending_activation_count');

        return $this->redirectToRoute('admin2_user_index');
    }
}
