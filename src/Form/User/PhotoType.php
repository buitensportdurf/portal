<?php

namespace App\Form\User;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Constraints\NotNull;

use function Symfony\Component\Translation\t;

/**
 * Its own form next to the profile, so changing the photo needs no password and leaves the rest alone.
 */
class PhotoType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('photo', FileType::class, [
                'label' => t('Profile photo'),
                'help' => t('A photo of your face works best; it is cut to a square.'),
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp,image/gif'],
                'constraints' => [
                    new NotNull(message: 'Choose a photo.'),
                    // GD decodes the whole image into memory, so the pixel count is capped too
                    new Image(
                        maxSize: '20M',
                        mimeTypes: ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
                        maxPixels: 50_000_000,
                        mimeTypesMessage: 'Choose a JPEG, PNG, WebP or GIF photo.',
                    ),
                ],
            ])
            ->add('upload', SubmitType::class, ['label' => t('Upload photo')]);
    }
}
