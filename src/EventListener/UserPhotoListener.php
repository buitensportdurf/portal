<?php

namespace App\EventListener;

use App\Entity\User;
use App\Service\ProfilePhotos;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;

/**
 * A deleted account takes its photo with it, wherever it is deleted (admin, commands).
 */
#[AsEntityListener(event: Events::postRemove, entity: User::class)]
readonly class UserPhotoListener
{
    public function __construct(
        private ProfilePhotos $photos,
    ) {}

    public function postRemove(User $user): void
    {
        $this->photos->delete($user);
    }
}
