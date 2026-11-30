<?php

namespace App\Form\Event;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\String\Slugger\SluggerInterface;

use function Symfony\Component\Translation\t;

/**
 * The part of an event link after /event/. Whatever is typed is made into a slug ("Weekend
 * Ardennen" becomes "weekend-ardennen"); left empty, one is made from the name when it is saved.
 */
class SlugType extends AbstractType
{
    public function __construct(
        private readonly SluggerInterface $slugger,
    ) {}

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new CallbackTransformer(
            fn(?string $slug) => $slug,
            function (?string $input) {
                $slug = $this->slugger->slug((string) $input)->lower()->toString();

                return $slug === '' ? null : $slug;
            },
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'label' => t('Link'),
            'required' => false,
            'help' => t('The part after /event/. Leave it empty to make one from the name.'),
            'attr' => ['placeholder' => t('made from the name')],
        ]);
    }

    public function getParent(): string
    {
        return TextType::class;
    }
}
