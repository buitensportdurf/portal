<?php

namespace App\Form\User;

use App\Entity\PushNotification;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\OptionsResolver\OptionsResolver;

use function Symfony\Component\Translation\t;

class PushNotificationsType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => PushNotification::class,
            'multiple' => true,
            'expanded' => true,
            // Shown as switches: each one is on or off
            'label_attr' => ['class' => 'checkbox-switch'],
            'required' => false,
            'label' => t('Push notifications on my devices'),
            'choice_label' => fn(PushNotification $notification) => $notification->label(),
            'help' => t('Only on devices where you turned notifications on.'),
        ]);
    }

    public function getParent(): string
    {
        return EnumType::class;
    }
}
