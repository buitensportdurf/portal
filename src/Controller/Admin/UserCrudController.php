<?php

namespace App\Controller\Admin;

use App\Entity\ActivationMethod;
use App\Entity\User;
use App\Service\RoleService;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

use function Symfony\Component\Translation\t;

class UserCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly RoleService                 $roles,
        private readonly UserPasswordHasherInterface $userPasswordHasher,
        private readonly CsrfTokenManagerInterface   $csrfTokenManager,
    ) {}

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->remove(Crud::PAGE_INDEX, Action::NEW)
            ->add(
                Crud::PAGE_INDEX,
                // A POST to the switch_user path of the firewall, carrying the user and the CSRF token
                Action::new('impersonate', 'Impersonate', 'fa fa-user')
                      // linkToRoute() would go through a redirecting admin URL, which drops the POST
                      ->linkToUrl(fn(User $user) => $this->generateUrl('user_switch', [
                          '_switch_user' => $user->getUserIdentifier(),
                          '_csrf_token' => $this->csrfTokenManager->getToken('switch_user')->getValue(),
                      ]))
                      ->renderAsForm()
                      ->displayIf(fn(User $user) => $this->isGranted('ROLE_ALLOWED_TO_SWITCH'))
            )
        ;
    }

    public function configureFields(string $pageName): iterable
    {
        if (Crud::PAGE_INDEX === $pageName) {
            yield IdField::new('id');
        }
        if (in_array($pageName, [Crud::PAGE_INDEX, Crud::PAGE_DETAIL])) {
            $roles = 'roles';
        } else {
            $roles = 'rawRoles';
        }

        yield TextField::new('username');
        yield TextField::new('name');
        yield TextField::new('email');
        yield TextField::new('password')
                       ->setFormType(RepeatedType::class)
                       ->setFormTypeOptions([
                           'type' => PasswordType::class,
                           'first_options' => ['label' => t('Password')],
                           'second_options' => ['label' => t('Repeat Password')],
                           'mapped' => false,
                       ])
                       ->setRequired($pageName === Crud::PAGE_NEW)
                       ->onlyOnForms()
        ;
        yield BooleanField::new('enabled');
        yield BooleanField::new('guest');
        yield BooleanField::new('membershipCheckExempt', t('Exempt from membership check'))
                          ->setHelp(t('Keep this account on even when the person is not a member in Conscribo'))
                          ->hideOnIndex();
        yield DateTimeField::new('membershipEndedAt', t('Guest since: membership ended'))->hideOnForm();
        yield TextField::new('conscriboCode', t('Conscribo relation number'))
                       ->setHelp(t('Links the account to this person in Conscribo, for the membership check; needed when their email address differs. Filled in automatically when the address matches exactly one person.'))
                       ->hideOnIndex();
        yield DateField::new('lastActiveOn', t('Last active'))->hideOnForm();
        yield DateTimeField::new('activatedAt', t('Activated'))->hideOnForm()->hideOnIndex();
        yield ChoiceField::new('activatedBy', t('Activated by'))->hideOnForm()->hideOnIndex()
                         ->setChoices(ActivationMethod::cases());
        yield ChoiceField::new($roles)->allowMultipleChoices()->setChoices($this->roles->getRoleChoices());
        yield AssociationField::new('groups');
    }

    /**
     * Switching an account on, or making a former member's account a member account again, counts
     * as activation by the committee.
     */
    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $original = $entityManager->getUnitOfWork()->getOriginalEntityData($entityInstance);
        if ($entityInstance instanceof User && $entityInstance->enabled && !$entityInstance->guest
            && (!($original['enabled'] ?? true) || $entityInstance->membershipEndedAt !== null)) {
            $entityInstance->activate(ActivationMethod::Committee);
        }
        parent::updateEntity($entityManager, $entityInstance);
    }

    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if ($entityInstance instanceof User && $entityInstance->enabled && !$entityInstance->guest) {
            $entityInstance->activate(ActivationMethod::Committee);
        }
        parent::persistEntity($entityManager, $entityInstance);
    }

    public function createNewFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        $formBuilder = parent::createNewFormBuilder($entityDto, $formOptions, $context);
        return $this->addPasswordEventListener($formBuilder);
    }

    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        $formBuilder = parent::createEditFormBuilder($entityDto, $formOptions, $context);
        return $this->addPasswordEventListener($formBuilder);
    }

    private function addPasswordEventListener(FormBuilderInterface $formBuilder): FormBuilderInterface
    {
        return $formBuilder->addEventListener(FormEvents::POST_SUBMIT, $this->hashPassword());
    }

    private function hashPassword(): callable
    {
        return function ($event) {
            $form = $event->getForm();
            if (!$form->isValid()) {
                return;
            }
            $password = $form->get('password')->getData();
            if ($password === null) {
                return;
            }

            $hash = $this->userPasswordHasher->hashPassword($this->getUser(), $password);
            $form->getData()->password = $hash;
        };
    }
}
