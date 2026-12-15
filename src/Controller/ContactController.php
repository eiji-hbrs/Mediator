<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ContactData;
use App\Form\ContactFormType;
use App\Security\ClientRateLimitKey;
use App\Service\ContactRequestSender;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class ContactController extends AbstractController
{
    public function __construct(
        private readonly ContactRequestSender $sender,
        private readonly RateLimiterFactoryInterface $contactLimiter,
        private readonly RateLimiterFactoryInterface $contactGlobalLimiter,
        private readonly ClientRateLimitKey $clientKey,
    ) {
    }

    #[Route('/contact', name: 'app_contact', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $form = $this->createForm(ContactFormType::class, new ContactData());
        $form->handleRequest($request);

        $status = Response::HTTP_OK;

        if ($form->isSubmitted()) {
            $status = Response::HTTP_UNPROCESSABLE_ENTITY;

            if ($form->isValid()) {
                // Piège anti-robot rempli : même réponse qu'un succès, sans envoi ni consommation du quota.
                if ('' !== trim((string) $form->get('website')->getData())) {
                    $this->addFlash('success', 'Votre message a bien été transmis.');

                    return $this->redirectToRoute('app_contact');
                }

                // Limite par client (IPv4 ou /64 IPv6), consommée seulement après validation (comme l'inscription) :
                // 5 messages valides par heure ; puis plafond global du site : 50 par heure.
                if (
                    !$this->contactLimiter->create($this->clientKey->fromRequest($request))->consume()->isAccepted()
                    || !$this->contactGlobalLimiter->create('global')->consume()->isAccepted()
                ) {
                    $form->addError(new FormError('Trop de messages envoyés. Réessayez plus tard.'));

                    return $this->render('contact/index.html.twig', ['form' => $form], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
                }

                $this->sender->send($form->getData());
                $this->addFlash('success', 'Votre message a bien été transmis.');

                return $this->redirectToRoute('app_contact');
            }
        }

        return $this->render('contact/index.html.twig', ['form' => $form], new Response(status: $status));
    }
}
