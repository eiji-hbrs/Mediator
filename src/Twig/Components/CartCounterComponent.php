<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/** Indicateur de panier de l'en-tête : se rafraîchit à l'événement Live « cart:updated ». */
#[AsLiveComponent('CartCounter', template: 'components/CartCounter.html.twig')]
final class CartCounterComponent
{
    use DefaultActionTrait;

    public function __construct(private readonly CartService $cart)
    {
    }

    public function getCount(): int
    {
        return $this->cart->count();
    }

    /** Aucune logique : la réception de l'événement déclenche le nouveau rendu. */
    #[LiveListener('cart:updated')]
    public function onCartUpdated(): void
    {
    }
}
