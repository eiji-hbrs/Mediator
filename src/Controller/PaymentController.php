<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Payment\PaymentGatewayInterface;
use App\Security\Voter\OrderVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Point d'entrée du paiement : délègue à la passerelle configurée. */
#[IsGranted('ROLE_USER')]
final class PaymentController extends AbstractController
{
    public function __construct(
        private readonly PaymentGatewayInterface $gateway,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/compte/commandes/{id}/payer', name: 'app_order_pay', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order')]
    public function pay(#[MapEntity(id: 'id')] Order $order): Response
    {
        if (!$this->isGranted(OrderVoter::PAY, $order)) {
            $this->addFlash('info', $this->translator->trans('flash.payment.not_pending'));

            return $this->redirectToRoute('app_order_show', ['id' => $order->getId()->toRfc4122()]);
        }

        return $this->redirect($this->gateway->start($order)->url);
    }
}
