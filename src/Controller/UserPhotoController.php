<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\User\PhotoType;
use App\Service\ProfilePhotos;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

/**
 * A member's profile photo: uploaded and removed from the profile page, shown to logged-in members only.
 */
#[Route('/user/photo', name: 'user_photo')]
#[IsGranted('ROLE_USER')]
class UserPhotoController extends AbstractController
{
    public function __construct(
        private readonly ProfilePhotos          $photos,
        private readonly EntityManagerInterface $em,
    ) {}

    #[Route('', name: '_upload', methods: ['POST'])]
    public function upload(Request $request): Response
    {
        $user = $this->member();
        $form = $this->createForm(PhotoType::class);
        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            // An upload over post_max_size arrives as an empty request
            $this->addFlash('error', t('The photo is too large.'));
        } elseif (!$form->isValid()) {
            foreach ($form->getErrors(true) as $error) {
                $this->addFlash('error', $error->getMessage());
            }
        } else {
            /** @var UploadedFile $file */
            $file = $form->get('photo')->getData();
            try {
                $this->photos->store($user, $file);
                $this->em->flush();
                $this->addFlash('success', t('Your photo has been saved.'));
            } catch (InvalidArgumentException) {
                $this->addFlash('error', t('This file could not be read as a photo.'));
            }
        }

        return $this->redirectToRoute('user_profile', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/delete', name: '_delete', methods: ['POST'])]
    #[IsCsrfTokenValid('user_photo_delete')]
    public function delete(): Response
    {
        $this->photos->delete($this->member());
        $this->em->flush();
        $this->addFlash('success', t('Your photo has been removed.'));

        return $this->redirectToRoute('user_profile', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * The name changes with every upload, so the browser may keep a photo for good.
     */
    #[Route('/{name}', name: '', requirements: ['name' => ProfilePhotos::NAME_PATTERN], methods: ['GET'])]
    public function show(string $name): Response
    {
        $stream = $this->photos->read($name);
        if ($stream === null) {
            throw $this->createNotFoundException();
        }

        $response = new StreamedResponse(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        });
        $response->headers->set('Content-Type', 'image/jpeg');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->setPrivate();
        $response->setMaxAge(31_536_000);
        $response->setImmutable();

        return $response;
    }

    private function member(): User
    {
        /** @var User $user */
        $user = $this->getUser();
        if ($user->guest) {
            throw $this->createAccessDeniedException('Guest accounts have no profile photo');
        }

        return $user;
    }
}
