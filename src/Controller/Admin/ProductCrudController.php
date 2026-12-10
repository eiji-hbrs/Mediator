<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Product;
use App\Enum\InstrumentFamily;
use App\Enum\InstrumentType;
use App\Service\StockManager;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use Symfony\Component\Form\Event\PostSubmitEvent;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vich\UploaderBundle\Form\Type\VichImageType;

/**
 * Catalogue : création, édition et désactivation des produits.
 * Pas de suppression : un produit désactivé (isActive = false) conserve l'historique
 * des commandes, dont les lignes sont des snapshots qui référencent le produit.
 */
#[IsGranted('ROLE_ADMIN')]
final class ProductCrudController extends AbstractCrudController
{
    public function __construct(private readonly StockManager $stockManager)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Product::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('produit')
            ->setEntityLabelInPlural('Produits')
            ->setPageTitle(Crud::PAGE_INDEX, 'Produits')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['name', 'brand']);
    }

    public function configureActions(Actions $actions): Actions
    {
        // Pas de suppression, ni unitaire ni en lot : on désactive via « Actif ».
        return $actions
            ->disable(Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('instrumentFamily', 'Famille')->setChoices(self::choixEnum(InstrumentFamily::cases(), static fn (InstrumentFamily $f): string => $f->label())))
            ->add(ChoiceFilter::new('instrumentType', 'Type d\'instrument')->setChoices(self::choixEnum(InstrumentType::cases(), static fn (InstrumentType $t): string => $t->label())))
            ->add(TextFilter::new('brand', 'Marque'))
            ->add(BooleanFilter::new('isActive', 'Actif'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')
            ->hideOnForm();

        yield TextField::new('name', 'Nom');
        yield TextField::new('brand', 'Marque');

        yield ChoiceField::new('instrumentType', 'Type d\'instrument')
            // La famille est dérivée du type par l'entité : elle n'est jamais saisie.
            ->setChoices(self::choixEnum(InstrumentType::cases(), static fn (InstrumentType $t): string => $t->label()));

        yield MoneyField::new('priceInCents', 'Prix TTC')
            ->setStoredAsCents(true)
            // Le formulaire renvoie un int (et non un float) au setter ; un dépassement de PHP_INT_MAX devient une erreur de formulaire.
            ->setFormTypeOption('input', 'integer')
            ->setCurrency('EUR');

        // Création : saisie directe. Édition : affichage seul (le formulaire ne réécrit jamais le stock,
        // qui a pu changer depuis l'ouverture de la page) + ajustement relatif appliqué atomiquement.
        $stock = IntegerField::new('stock', 'Stock');
        if (Crud::PAGE_EDIT === $pageName) {
            $stock->setFormTypeOption('disabled', true)
                ->setHelp('Lecture seule : utilisez l\'ajustement ci-dessous (le stock peut évoluer pendant que vous éditez).');
        }
        yield $stock;

        yield IntegerField::new('stockAdjustment', 'Ajustement de stock (+/−)')
            ->setFormTypeOptions(['mapped' => false, 'required' => false])
            ->setHelp(\sprintf('Quantité à ajouter (positive) ou retirer (négative) ; 0 ou vide = aucun changement. Résultat entre 0 et %d.', StockManager::MAX_STOCK))
            ->onlyWhenUpdating();
        yield BooleanField::new('isActive', 'Actif');

        // Affichage : le nom de fichier seul est stocké en base, servi depuis public/uploads/products/.
        yield ImageField::new('imageFilename', 'Miniature')
            ->setBasePath('uploads/products')
            ->hideOnForm();

        // Upload : géré par VichUploader (mapping « products », namer UniqidNamer).
        // Le nom fourni par l'utilisateur n'est jamais conservé ; contraintes dans l'entité (type, 2 Mo).
        // Champ générique (pas ImageField) : EasyAdmin n'injecte pas ses propres options d'upload.
        yield Field::new('imageFile', 'Image')
            ->setFormType(VichImageType::class)
            ->setFormTypeOptions([
                'required' => false,
                'allow_delete' => false,
                'download_uri' => false,
            ])
            ->setHelp('JPEG, PNG ou WebP, 2 Mo et 4000 × 4000 px maximum.')
            ->onlyOnForms();

        yield TextareaField::new('description', 'Description')
            ->hideOnIndex();

        yield TextField::new('slug', 'Slug')
            ->onlyOnDetail();

        yield DateTimeField::new('createdAt', 'Créé le')
            ->hideOnForm();

        yield DateTimeField::new('updatedAt', 'Modifié le')
            ->onlyOnDetail();
    }

    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        $builder = parent::createEditFormBuilder($entityDto, $formOptions, $context);

        // Après la validation (priorité basse) : on n'ajuste le stock que si le reste du formulaire est valide.
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (PostSubmitEvent $event): void {
            $form = $event->getForm();
            $product = $event->getData();
            if (!$form->isValid() || !$product instanceof Product || !$form->has('stockAdjustment')) {
                return;
            }

            $delta = (int) $form->get('stockAdjustment')->getData();
            if (!$this->stockManager->adjust($product->getId(), $delta)) {
                $form->get('stockAdjustment')->addError(new FormError('Ajustement refusé : le stock doit rester compris entre 0 et '.StockManager::MAX_STOCK.'. Le stock n\'a pas été modifié.'));
            }
        }, -100);

        return $builder;
    }

    /**
     * Associe chaque libellé à son cas d'enum (format attendu par les choix EasyAdmin : libellé => valeur).
     *
     * @template T of \UnitEnum
     *
     * @param list<T>                 $cas
     * @param callable(T): string     $libelle
     *
     * @return array<string, T>
     */
    private static function choixEnum(array $cas, callable $libelle): array
    {
        $choix = [];
        foreach ($cas as $unCas) {
            $choix[$libelle($unCas)] = $unCas;
        }

        return $choix;
    }
}
