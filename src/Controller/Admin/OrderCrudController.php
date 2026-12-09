<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Service\OrderAdminTransitioner;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\CollectionField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Commandes en lecture seule : aucune création, aucune édition, aucune suppression.
 *
 * Le statut ne se modifie jamais ici : il est affiché seulement. Les transitions
 * (expédier, annuler, rembourser) sont des formulaires POST vers OrderTransitionController,
 * qui passe par le workflow « order_process » (OrderAdminTransitioner).
 */
#[IsGranted('ROLE_ADMIN')]
final class OrderCrudController extends AbstractCrudController
{
    public function __construct(private readonly OrderAdminTransitioner $transitioner)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Order::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('commande')
            ->setEntityLabelInPlural('Commandes')
            ->setPageTitle(Crud::PAGE_INDEX, 'Commandes')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['reference', 'customerEmail']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $actions->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);

        // Transitions du workflow « order_process » : visibles seulement si la transition est possible.
        $transitions = [
            'ship' => ['Expédier', 'fa fa-truck', 'btn btn-primary'],
            'cancel' => ['Annuler', 'fa fa-ban', 'btn btn-warning'],
            'refund' => ['Rembourser', 'fa fa-rotate-left', 'btn btn-danger'],
        ];
        foreach ($transitions as $transition => [$label, $icone, $classe]) {
            $action = Action::new('transition_'.$transition, $label, $icone)
                // La cible est exigée par EasyAdmin ; le template affiche un formulaire POST, jamais un lien GET.
                ->linkToRoute('admin_order_apply_transition', fn (Order $order): array => [
                    'id' => $order->getId()->toRfc4122(),
                    'transition' => $transition,
                ])
                ->setTemplatePath('admin/action/order_transition.html.twig')
                ->setCssClass($classe)
                ->displayIf(fn (Order $order): bool => $this->transitioner->peutAppliquer($order, $transition));
            $actions->add(Crud::PAGE_DETAIL, $action);
            $actions->add(Crud::PAGE_INDEX, $action);
        }

        return $actions;
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(self::choixStatuts()));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant');

        yield TextField::new('reference', 'Référence');
        yield TextField::new('customerEmail', 'Client (email)');

        // Affichage seul : jamais de champ de saisie pour le statut (EDIT désactivé).
        yield ChoiceField::new('status', 'Statut')
            ->setChoices(self::choixStatuts());

        yield MoneyField::new('totalInCents', 'Total TTC')
            ->setStoredAsCents(true)
            ->setCurrency('EUR');

        yield MoneyField::new('shippingInCents', 'Frais de livraison')
            ->setStoredAsCents(true)
            ->setCurrency('EUR')
            ->hideOnIndex();

        yield DateTimeField::new('createdAt', 'Date de commande');

        yield TextField::new('shippingAddress.fullName', 'Destinataire')->onlyOnDetail();
        yield TextField::new('shippingAddress.street', 'Adresse')->onlyOnDetail();
        yield TextField::new('shippingAddress.streetComplement', 'Complément')->onlyOnDetail();
        yield TextField::new('shippingAddress.postalCode', 'Code postal')->onlyOnDetail();
        yield TextField::new('shippingAddress.city', 'Ville')->onlyOnDetail();
        yield TextField::new('shippingAddress.countryCode', 'Pays')->onlyOnDetail();

        yield DateTimeField::new('paidAt', 'Payée le')->onlyOnDetail();

        // Lignes figées au moment de l'achat (snapshot OrderItem), affichées en tableau.
        yield CollectionField::new('items', 'Lignes de commande')
            ->onlyOnDetail()
            ->setTemplatePath('admin/field/order_items.html.twig');
    }

    /** @return array<string, OrderStatus> libellé => statut */
    private static function choixStatuts(): array
    {
        $choix = [];
        foreach (OrderStatus::cases() as $statut) {
            $choix[$statut->label()] = $statut;
        }

        return $choix;
    }
}
