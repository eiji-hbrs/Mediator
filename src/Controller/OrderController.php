<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Entity\User;
use App\Repository\OrderRepository;
use App\Security\Voter\OrderVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Historique des commandes du client connecté. */
#[IsGranted('ROLE_USER')]
final class OrderController extends AbstractController
{
    #[Route('/compte/commandes', name: 'app_orders', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, OrderRepository $orders): Response
    {
        return $this->render('order/index.html.twig', ['orders' => $orders->findForCustomer($user)]);
    }

    #[Route('/compte/commandes/{id}', name: 'app_order_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order')]
    public function show(#[MapEntity(id: 'id')] Order $order): Response
    {
        return $this->render('order/show.html.twig', ['order' => $order]);
    }
}
