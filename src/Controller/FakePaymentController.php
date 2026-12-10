<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Payment\FakePaymentGateway;
use App\Payment\PaymentFeedback;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentProcessor;
use App\Security\Voter\OrderVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Fausse passerelle bancaire (mode simulation, CLAUDE.md §4.4) : trois boutons, aucun vrai paiement. */
#[IsGranted('ROLE_USER')]
final class FakePaymentController extends AbstractController
{
    public function __construct(
        private readonly PaymentGatewayInterface $gateway,
        private readonly PaymentProcessor $processor,
        #[Autowire('%app.fake_payment_enabled%')]
        private readonly bool $fakePaymentEnabled,
    ) {
    }

    /** La page factice n'existe que si elle est activée ET si la passerelle active est la fausse. */
    private function fakeGateway(): FakePaymentGateway
    {
        if (!$this->fakePaymentEnabled || !$this->gateway instanceof FakePaymentGateway) {
            throw $this->createNotFoundException();
        }

        return $this->gateway;
    }

    #[Route('/commande/{id}/paiement-factice', name: 'app_fake_payment', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order')]
    public function show(#[MapEntity(id: 'id')] Order $order): Response
    {
        $this->fakeGateway();

        if (!$this->isGranted(OrderVoter::PAY, $order)) {
            return $this->notPayable($order);
        }

        return $this->render('payment/fake.html.twig', ['order' => $order]);
    }

    #[Route('/commande/{id}/paiement-factice', name: 'app_fake_payment_submit', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order')]
    public function submit(Request $request, #[MapEntity(id: 'id')] Order $order): Response
    {
        $gateway = $this->fakeGateway();
        $outcome = PaymentOutcome::tryFrom($request->request->getString('outcome'));
        if (null === $outcome || !$this->isCsrfTokenValid('fake_payment_'.$order->getId()->toRfc4122(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF ou action invalide.');
        }

        if (!$this->isGranted(OrderVoter::PAY, $order)) {
            return $this->notPayable($order);
        }

        $orderId = $order->getId()->toRfc4122();
        $feedback = $this->processor->process($order, $gateway->createResult($outcome));

        // Après un résultat, le détail de la commande ; après un échec, la page de paiement pour réessayer
        // (le panier est vidé depuis la création de la commande : le checkout n'est plus un retour possible).
        [$type, $message, $route] = match ($feedback) {
            PaymentFeedback::Paid => ['success', 'Paiement accepté : votre commande est confirmée. Un email de confirmation vous a été envoyé.', 'app_order_show'],
            PaymentFeedback::Declined => ['error', 'Paiement refusé : fonds insuffisants. Vous pouvez réessayer.', 'app_fake_payment'],
            PaymentFeedback::Abandoned => ['info', 'Paiement abandonné : votre commande a été annulée.', 'app_order_show'],
            PaymentFeedback::OutOfStock => ['error', 'Un article n\'est plus disponible en quantité suffisante : votre commande a été annulée, rien n\'a été débité.', 'app_order_show'],
            PaymentFeedback::TemporaryFailure => ['error', 'Le paiement n\'a pas pu aboutir, réessayez. Rien n\'a été débité.', 'app_fake_payment'],
            PaymentFeedback::AbandonTemporaryFailure => ['error', 'L\'abandon n\'a pas pu être enregistré, réessayez. Rien n\'a été débité.', 'app_fake_payment'],
            PaymentFeedback::AlreadyProcessed => ['info', 'Cette commande a déjà été traitée.', 'app_order_show'],
        };
        $this->addFlash($type, $message);

        return $this->redirectToRoute($route, ['id' => $orderId]);
    }

    private function notPayable(Order $order): Response
    {
        $this->addFlash('info', 'Cette commande n\'est plus en attente de paiement.');

        return $this->redirectToRoute('app_order_show', ['id' => $order->getId()->toRfc4122()]);
    }
}
