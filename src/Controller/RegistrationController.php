<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\RegistrationData;
use App\Exception\EmailAlreadyUsedException;
use App\Form\RegistrationFormType;
use App\Service\UserRegistration;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class RegistrationController extends AbstractController
{
    public function __construct(
        private readonly UserRegistration $registration,
        private readonly Security $security,
        private readonly RateLimiterFactoryInterface $registrationLimiter,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request): Response
    {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_home');
        }

        $form = $this->createForm(RegistrationFormType::class, new RegistrationData());
        $form->handleRequest($request);

        $status = Response::HTTP_OK;

        if ($form->isSubmitted()) {
            $status = Response::HTTP_UNPROCESSABLE_ENTITY;

            if ($form->isValid()) {
                // Limite de débit par IP, juste avant la création : seuls les formulaires soumis et valides comptent
                // (une faute de frappe ou un jeton CSRF invalide ne consomme pas le quota). Au-delà, aucun compte n'est créé.
                if (!$this->registrationLimiter->create($request->getClientIp() ?? 'inconnue')->consume()->isAccepted()) {
                    $form->addError(new FormError($this->translator->trans('error.registration.rate_limited')));

                    return $this->render('security/register.html.twig', ['form' => $form], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
                }

                try {
                    $user = $this->registration->register($form->getData());
                } catch (EmailAlreadyUsedException $e) {
                    $form->get('email')->addError(new FormError($this->translator->trans('registration.email.already_used', [], 'validators')));

                    return $this->render('security/register.html.twig', ['form' => $form], new Response(status: $status));
                }
                $this->addFlash('success', $this->translator->trans('flash.register.welcome'));

                // Connexion automatique : le client arrive directement connecté.
                return $this->security->login($user, 'form_login', 'main')
                    ?? $this->redirectToRoute('app_home');
            }
        }

        return $this->render('security/register.html.twig', [
            'form' => $form,
        ], new Response(status: $status));
    }
}
