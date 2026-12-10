<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Product;
use App\Enum\InstrumentFamily;
use App\Enum\InstrumentType;
use App\Form\Admin\LabelValueType;
use App\Form\Admin\ProductImageType;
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
use EasyCorp\Bundle\EasyAdminBundle\Field\CollectionField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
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
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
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
    private const CHAMP_JETON = 'stockAdjustmentToken';
    private const ATTRIBUT_AJUSTEMENT = '_stock_adjustment';
    private const CLE_SESSION_JETONS = 'admin_stock_adjustment_tokens';
    private const MAX_JETONS = 20;

    public function __construct(
        private readonly StockManager $stockManager,
        private readonly RequestStack $requestStack,
    ) {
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
            ->setSearchFields(['reference', 'name', 'brand']);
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
        yield FormField::addTab('Général');

        yield IdField::new('id', 'Identifiant')
            ->hideOnForm();

        // Obligatoire et unique (ex. MED-LYR-007) ; mise en majuscules par l'entité.
        yield TextField::new('reference', 'Référence')
            ->setHelp('Lettres, chiffres et tirets, 3 à 32 caractères (ex. MED-LYR-007).')
            // Champ vide → '' (et non null) : NotBlank répond au lieu d'une erreur 500 sur le setter typé string.
            ->setFormTypeOption('empty_data', '');
        yield TextField::new('name', 'Nom')->setFormTypeOption('empty_data', '');
        yield TextField::new('brand', 'Marque')->setFormTypeOption('empty_data', '');

        yield ChoiceField::new('instrumentType', 'Type d\'instrument')
            // La famille est dérivée du type par l'entité : elle n'est jamais saisie.
            ->setChoices(self::choixEnum(InstrumentType::cases(), static fn (InstrumentType $t): string => $t->label()));

        yield MoneyField::new('priceInCents', 'Prix TTC')
            ->setStoredAsCents(true)
            // Le formulaire renvoie un int (et non un float) au setter ; un dépassement de PHP_INT_MAX devient une erreur de formulaire.
            ->setFormTypeOption('input', 'integer')
            ->setCurrency('EUR');

        yield BooleanField::new('isActive', 'Actif');

        yield TextField::new('slug', 'Slug')
            ->onlyOnDetail();

        yield DateTimeField::new('createdAt', 'Créé le')
            ->hideOnForm();

        yield DateTimeField::new('updatedAt', 'Modifié le')
            ->onlyOnDetail();

        yield FormField::addTab('Fiche');

        yield TextField::new('origin', 'Origine')
            ->setHelp('Facultatif, 120 caractères max.')
            ->hideOnIndex();

        yield TextareaField::new('summary', 'Accroche')
            ->setHelp('200 caractères max. Affichée sur la carte du catalogue.')
            ->hideOnIndex();

        yield TextareaField::new('description', 'Description')
            ->hideOnIndex();

        yield CollectionField::new('highlights', 'Points forts')
            ->setEntryType(LabelValueType::class)
            ->setFormTypeOption('entry_options', ['label_max_length' => 40, 'value_max_length' => 120])
            ->allowAdd()
            ->allowDelete()
            ->setHelp(\sprintf('%d points forts au plus. Une ligne vide est ignorée.', Product::MAX_HIGHLIGHTS))
            ->hideOnIndex();

        yield CollectionField::new('specifications', 'Caractéristiques')
            ->setEntryType(LabelValueType::class)
            ->setFormTypeOption('entry_options', ['label_max_length' => 60, 'value_max_length' => 255])
            ->allowAdd()
            ->allowDelete()
            ->setHelp(\sprintf('%d caractéristiques au plus. Une ligne vide est ignorée.', Product::MAX_SPECIFICATIONS))
            ->hideOnIndex();

        yield FormField::addTab('Galerie');

        // Affichage : le nom de fichier seul est stocké en base, servi depuis public/uploads/products/.
        yield ImageField::new('imageFilename', 'Miniature')
            ->setBasePath('uploads/products')
            ->hideOnForm();

        // Upload : géré par VichUploader (mapping « products », namer Base64Namer).
        // Le nom fourni par l'utilisateur n'est jamais conservé ; contraintes dans l'entité (type, 2 Mo).
        // Champ générique (pas ImageField) : EasyAdmin n'injecte pas ses propres options d'upload.
        yield Field::new('imageFile', 'Image principale')
            ->setFormType(VichImageType::class)
            ->setFormTypeOptions([
                'required' => false,
                'allow_delete' => false,
                'download_uri' => false,
                'attr' => ['accept' => 'image/png, image/jpeg, image/webp'],
            ])
            ->setHelp('JPEG, PNG ou WebP, 2 Mo et 4000 × 4000 px maximum.')
            ->onlyOnForms();

        // Galerie : ajout et suppression passent par addImage()/removeImage() (by_reference false).
        yield CollectionField::new('images', 'Galerie')
            ->setEntryType(ProductImageType::class)
            ->setFormTypeOption('by_reference', false)
            ->allowAdd()
            ->allowDelete()
            ->setHelp(\sprintf('%d images de galerie au plus, en plus de l\'image principale. Chaque image : JPEG, PNG ou WebP, 2 Mo.', Product::MAX_GALLERY_IMAGES));

        yield FormField::addTab('Stock');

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
    }

    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        $builder = parent::createEditFormBuilder($entityDto, $formOptions, $context);
        $request = $context->getRequest();

        // Jeton à usage unique contre la double soumission : émis à l'affichage (GET), mémorisé en session,
        // consommé une seule fois à l'enregistrement. Au renvoi d'un formulaire invalide, la valeur soumise est conservée.
        $builder->add(self::CHAMP_JETON, HiddenType::class, [
            'mapped' => false,
            'required' => false,
            'data' => $request->isMethod('GET') ? $this->emettreJeton($request, $entityDto->getInstance()) : null,
        ]);

        // Après la validation (priorité basse) : on contrôle les bornes sur le stock lu, puis on met l'ajustement de côté.
        // Il n'est appliqué qu'en updateEntity(), dans la même transaction que l'enregistrement du produit.
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (PostSubmitEvent $event) use ($request): void {
            $form = $event->getForm();
            $product = $event->getData();
            if (!$form->isValid() || !$product instanceof Product || !$form->has('stockAdjustment')) {
                return;
            }

            $delta = (int) $form->get('stockAdjustment')->getData();
            if (0 === $delta) {
                return;
            }

            // Contrôle sur la valeur lue (réponse 422 propre) ; l'UPDATE conditionnel reste le garde-fou en base
            // si une vente concurrente change le stock entre la lecture et l'écriture.
            $resultat = $product->getStock() + $delta;
            if ($resultat < 0 || $resultat > StockManager::MAX_STOCK) {
                $form->get('stockAdjustment')->addError(new FormError('Ajustement refusé : le stock doit rester compris entre 0 et '.StockManager::MAX_STOCK.'. Le stock n\'a pas été modifié.'));

                return;
            }

            $request->attributes->set(self::ATTRIBUT_AJUSTEMENT, [$delta, (string) $form->get(self::CHAMP_JETON)->getData()]);
        }, -100);

        return $builder;
    }

    /**
     * Enregistre le produit et applique l'ajustement de stock dans une seule transaction : si l'enregistrement échoue,
     * le stock n'a pas bougé. Jeton absent, inconnu ou déjà consommé : l'ajustement est ignoré (avertissement) et le reste
     * de l'édition est enregistré (option la plus simple : on ne perd pas les autres modifications, et le stock ne peut
     * jamais être appliqué deux fois). Ajustement refusé en base : rien n'est enregistré (erreur).
     *
     * @param Product $entityInstance
     */
    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $request = $this->requestStack->getCurrentRequest();
        $ajustement = $request?->attributes->get(self::ATTRIBUT_AJUSTEMENT);
        if (null === $request || !\is_array($ajustement)) {
            parent::updateEntity($entityManager, $entityInstance);

            return;
        }

        [$delta, $jeton] = $ajustement;
        if (!$this->consommerJeton($request, $jeton, $entityInstance)) {
            $this->addFlash('warning', 'Ajustement de stock ignoré : ce formulaire a déjà été envoyé (ou a expiré). Le stock n\'a pas été modifié ; les autres modifications ont été enregistrées.');
            parent::updateEntity($entityManager, $entityInstance);

            return;
        }

        // Transaction manuelle (et non wrapInTransaction) : ce dernier fait un flush() implicite avant le commit, qui
        // écrirait les images de galerie modifiées (cascade persist) et les fichiers (Vich) même si l'ajustement est refusé.
        $connexion = $entityManager->getConnection();
        $connexion->beginTransaction();
        try {
            if (!$this->stockManager->adjust($entityInstance->getId(), $delta)) {
                // Aucun flush : ni produit, ni images, ni fichier écrits. On annule puis on détache tout l'état en mémoire
                // du formulaire (images modifiées ou nouvelles, fichiers temporaires non déplacés).
                $connexion->rollBack();
                $entityManager->clear();
                $applique = false;
            } else {
                $entityManager->persist($entityInstance);
                $entityManager->flush();
                $connexion->commit();
                $applique = true;
            }
        } catch (\Throwable $e) {
            // Tout est annulé (stock compris) : le jeton redevient utilisable pour réessayer.
            if ($connexion->isTransactionActive()) {
                $connexion->rollBack();
            }
            $this->memoriserJeton($request, $jeton, $entityInstance);

            throw $e;
        }

        if (!$applique) {
            $this->addFlash('danger', 'Ajustement refusé : le stock a changé entre-temps et le résultat sortirait des bornes. Rien n\'a été enregistré ; rechargez la page et recommencez.');
        }
    }

    private function emettreJeton(Request $request, object $product): string
    {
        $jeton = bin2hex(random_bytes(16));
        $this->memoriserJeton($request, $jeton, $product);

        return $jeton;
    }

    private function memoriserJeton(Request $request, string $jeton, object $product): void
    {
        $session = $request->getSession();
        $jetons = $session->get(self::CLE_SESSION_JETONS, []);
        $jetons[$jeton] = $product instanceof Product ? $product->getId()->toRfc4122() : '';
        $session->set(self::CLE_SESSION_JETONS, \array_slice($jetons, -self::MAX_JETONS, null, true));
    }

    /** Retire le jeton de la session (usage unique) ; vrai s'il existait pour ce produit. */
    private function consommerJeton(Request $request, string $jeton, Product $product): bool
    {
        $session = $request->getSession();
        $jetons = $session->get(self::CLE_SESSION_JETONS, []);
        if ('' === $jeton || ($jetons[$jeton] ?? null) !== $product->getId()->toRfc4122()) {
            return false;
        }
        unset($jetons[$jeton]);
        $session->set(self::CLE_SESSION_JETONS, $jetons);

        return true;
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
