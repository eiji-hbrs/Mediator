<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ContactData;
use App\Form\ContactFormType;
use App\Service\ContactRequestSender;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ContactController extends AbstractController
{
    public function __construct(
        private readonly ContactRequestSender $sender,
        private readonly RateLimiterFactoryInterface $contactLimiter,
        private readonly TranslatorInterface $translator,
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
                    $this->addFlash('success', $this->translator->trans('flash.contact.sent'));

                    return $this->redirectToRoute('app_contact');
                }

                // Limite par IP, consommée seulement après validation (comme l'inscription) : 5 messages valides par heure.
                if (!$this->contactLimiter->create($request->getClientIp() ?? 'inconnue')->consume()->isAccepted()) {
                    $form->addError(new FormError($this->translator->trans('error.contact.rate_limited')));

                    return $this->render('contact/index.html.twig', ['form' => $form], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
                }

                $this->sender->send($form->getData());
                $this->addFlash('success', $this->translator->trans('flash.contact.sent'));

                return $this->redirectToRoute('app_contact');
            }
        }

        return $this->render('contact/index.html.twig', ['form' => $form], new Response(status: $status));
    }
}
