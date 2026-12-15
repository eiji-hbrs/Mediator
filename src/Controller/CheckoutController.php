<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CheckoutData;
use App\Entity\ShippingAddress;
use App\Entity\User;
use App\Exception\OrderPlacementException;
use App\Form\CheckoutFormType;
use App\Payment\PaymentGatewayInterface;
use App\Service\CartService;
use App\Service\OrderPlacer;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Défense en profondeur : en plus de la règle access_control « ^/commande ». */
#[IsGranted('ROLE_USER')]
final class CheckoutController extends AbstractController
{
    public function __construct(
        private readonly CartService $cart,
        private readonly OrderPlacer $orderPlacer,
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly RateLimiterFactoryInterface $checkoutLimiter,
        #[Autowire('%app.shipping_flat_fee_in_cents%')]
        private readonly int $shippingFlatFeeInCents,
    ) {
    }

    #[Route('/commande', name: 'app_checkout', methods: ['GET', 'POST'])]
    public function checkout(Request $request, #[CurrentUser] User $user): Response
    {
        $lines = $this->cart->getItems();
        if ([] === $lines) {
            $this->addFlash('error', 'Votre panier est vide.');

            return $this->redirectToRoute('app_cart');
        }

        $data = new CheckoutData();
        $data->fullName = trim($user->getFirstName().' '.$user->getLastName());
        $data->cartFingerprint = $this->cart->fingerprint();

        $form = $this->createForm(CheckoutFormType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // 10 commandes par heure et par utilisateur, consommé après validation et avant la création.
            if (!$this->checkoutLimiter->create($user->getId()->toRfc4122())->consume()->isAccepted()) {
                $form->addError(new FormError('Trop de commandes passées récemment. Réessayez plus tard.'));

                return $this->render('checkout/index.html.twig', $this->vueRecapitulatif($form, $lines), new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
            }

            try {
                $order = $this->orderPlacer->place($user, new ShippingAddress(
                    (string) $data->fullName,
                    (string) $data->street,
                    (string) $data->postalCode,
                    (string) $data->city,
                    (string) $data->countryCode,
                    '' === (string) $data->streetComplement ? null : $data->streetComplement,
                ), (string) $data->cartFingerprint);
            } catch (OrderPlacementException $e) {
                $this->addFlash('error', $e->getMessage());

                // Retour au récapitulatif à jour (nouvelle empreinte).
                return $this->redirectToRoute($this->cart->count() > 0 ? 'app_checkout' : 'app_cart');
            }

            $this->addFlash('success', 'Votre commande a bien été enregistrée.');

            // La commande est enregistrée (« pending_payment ») : on enchaîne sur le paiement.
            return $this->redirect($this->paymentGateway->start($order)->url);
        }

        return $this->render('checkout/index.html.twig', $this->vueRecapitulatif($form, $lines), new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * @param list<mixed>|array<mixed> $lines
     *
     * @return array<string, mixed>
     */
    private function vueRecapitulatif(FormInterface $form, array $lines): array
    {
        $subtotal = $this->cart->getSubtotalInCents();

        return [
            'form' => $form,
            'lines' => $lines,
            'subtotalInCents' => $subtotal,
            'shippingInCents' => $this->shippingFlatFeeInCents,
            'totalInCents' => $subtotal + $this->shippingFlatFeeInCents,
        ];
    }
}
