<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Comptes clients : liste, détail et édition des seuls rôles.
 * Pas de création (les comptes viennent de l'inscription), pas de suppression,
 * pas de champ mot de passe.
 */
#[IsGranted('ROLE_ADMIN')]
final class UserCrudController extends AbstractCrudController
{
    private const ROLES_DISPONIBLES = [
        'ROLE_USER' => 'ROLE_USER',
        'ROLE_ADMIN' => 'ROLE_ADMIN',
    ];

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('utilisateur')
            ->setEntityLabelInPlural('Utilisateurs')
            ->setPageTitle(Crud::PAGE_INDEX, 'Utilisateurs')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['email', 'firstName', 'lastName']);
    }

    public function configureActions(Actions $actions): Actions
    {
        // Création et suppression désactivées : seule l'édition des rôles est autorisée.
        return $actions
            ->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(TextFilter::new('email', 'Email'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')
            ->hideOnForm();

        yield EmailField::new('email', 'Email')
            ->hideOnForm();

        yield TextField::new('firstName', 'Prénom')
            ->hideOnForm();

        yield TextField::new('lastName', 'Nom')
            ->hideOnForm();

        // Seul champ éditable : les rôles. ROLE_USER est implicite (ajouté par l'entité).
        yield ChoiceField::new('roles', 'Rôles')
            ->setChoices(self::ROLES_DISPONIBLES)
            ->allowMultipleChoices()
            ->renderAsBadges()
            ->renderExpanded();

        yield DateTimeField::new('createdAt', 'Inscrit le')
            ->hideOnForm();
    }

    /**
     * Empêche un administrateur de retirer son propre ROLE_ADMIN : l'erreur est
     * affichée sur le champ « Rôles » et rien n'est enregistré.
     */
    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        $formBuilder = parent::createEditFormBuilder($entityDto, $formOptions, $context);
        $connecte = $this->getUser();

        $formBuilder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event) use ($connecte): void {
            $utilisateur = $event->getData();

            if (!$utilisateur instanceof User || !$connecte instanceof User) {
                return;
            }

            if ($utilisateur->getId()->equals($connecte->getId()) && !\in_array('ROLE_ADMIN', $utilisateur->getRoles(), true)) {
                $event->getForm()->get('roles')->addError(new FormError(
                    'Vous ne pouvez pas retirer votre propre rôle administrateur.',
                ));
            }
        });

        return $formBuilder;
    }
}
