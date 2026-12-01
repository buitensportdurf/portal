<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\Security\RememberMeTokenRepository;
use App\Security\RememberedDevices;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

/**
 * The devices a member stays logged in on, to log one out (a lost phone, a shared computer).
 */
#[Route('/user/devices', name: 'user_devices')]
#[IsGranted('ROLE_USER')]
class DeviceController extends AbstractController
{
    public function __construct(
        private readonly RememberMeTokenRepository $tokens,
        private readonly RememberedDevices         $devices,
    ) {}

    #[Route('', name: '', methods: ['GET'])]
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->render('user/devices.html.twig', [
            'tokens' => $this->tokens->activeFor($user),
            'current' => $this->devices->currentSeries($request),
        ]);
    }

    #[Route('/logout', name: '_logout', methods: ['POST'])]
    #[IsCsrfTokenValid('device_logout', tokenKey: '_token')]
    public function logout(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $series = $request->request->getString('series');
        if ($series !== '' && $series !== $this->devices->currentSeries($request)) {
            $this->tokens->deleteSeries($series, $user);
            $this->addFlash('success', t('The device has been logged out.'));
        }

        return $this->redirectToRoute('user_devices', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/logout-others', name: '_logout_others', methods: ['POST'])]
    #[IsCsrfTokenValid('device_logout', tokenKey: '_token')]
    public function logoutOthers(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $this->tokens->deleteForUser($user, $this->devices->currentSeries($request));
        $this->addFlash('success', t('All other devices have been logged out.'));

        return $this->redirectToRoute('user_devices', [], Response::HTTP_SEE_OTHER);
    }
}
