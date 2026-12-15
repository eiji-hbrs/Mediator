<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Order;
use App\Exception\OrderTransitionException;
use App\Service\OrderAdminTransitioner;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Transitions de commande du back-office : POST uniquement, jeton CSRF par commande et par transition, version attendue de la commande (contrôle optimiste). */
#[IsGranted('ROLE_ADMIN')]
final class OrderTransitionController extends AbstractController
{
    public function __construct(private readonly OrderAdminTransitioner $transitioner)
    {
    }

    #[Route(
        '/admin/commande/{id}/transition/{transition}',
        name: 'admin_order_apply_transition',
        requirements: ['id' => Requirement::UUID, 'transition' => 'ship|cancel|refund'],
        methods: ['POST'],
    )]
    public function __invoke(Request $request, #[MapEntity(id: 'id')] Order $order, string $transition): RedirectResponse
    {
        $id = $order->getId()->toRfc4122();

        if (!$this->isCsrfTokenValid(self::tokenId($transition, $id), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide : l\'action n\'a pas été exécutée.');
        } elseif (false === $version = filter_var($request->request->get('version'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            $this->addFlash('danger', 'Version de la commande manquante ou invalide : l\'action n\'a pas été exécutée.');
        } else {
            try {
                $this->addFlash('success', $this->transitioner->appliquer($order, $transition, $version));
            } catch (OrderTransitionException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        return $this->redirectToRoute('admin_order_detail', ['entityId' => $id]);
    }

    public static function tokenId(string $transition, string $orderId): string
    {
        return sprintf('admin_order_%s_%s', $transition, $orderId);
    }
}
