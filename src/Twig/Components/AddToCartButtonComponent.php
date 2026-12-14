<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Product;
use App\Exception\CartException;
use App\Repository\ProductRepository;
use App\Service\CartService;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/** Choix de quantité et bouton « Ajouter au panier » (fiche produit). */
#[AsLiveComponent('AddToCartButton', template: 'components/AddToCartButton.html.twig')]
final class AddToCartButtonComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    /** UUID (RFC 4122) du produit. */
    #[LiveProp]
    public string $productId = '';

    /** Chaîne : un champ numérique vidé par l'internaute ne doit pas provoquer d'erreur de type. */
    #[LiveProp(writable: true)]
    public string $quantity = '1';

    #[LiveProp]
    public ?string $message = null;

    #[LiveProp]
    public bool $success = false;

    private ?Product $product = null;

    public function __construct(
        private readonly CartService $cart,
        private readonly ProductRepository $products,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function getProduct(): ?Product
    {
        return $this->product ??= $this->products->findActiveById($this->productId);
    }

    public function getMaxQuantity(): int
    {
        $product = $this->getProduct();

        return null === $product ? 0 : CartService::maxQuantityFor($product);
    }

    #[LiveAction]
    public function add(): void
    {
        $this->message = null;
        $this->success = false;

        $product = $this->getProduct();
        if (null === $product) {
            $this->message = $this->translator->trans('error.cart.product_unavailable');

            return;
        }

        $requested = filter_var($this->quantity, \FILTER_VALIDATE_INT);
        $requested = false === $requested ? 1 : max(1, $requested);

        try {
            $change = $this->cart->add($product, $requested);
            $this->success = true;
            $this->message = $change->capped
                ? $this->translator->trans('cart.message.added_capped', ['quantity' => $change->quantity])
                : $this->translator->trans('cart.message.added', ['quantity' => $change->quantity]);
        } catch (CartException $e) {
            $this->message = $e->getTranslatableMessage()->trans($this->translator);
        }

        $this->quantity = '1';
        $this->emit('cart:updated');
    }
}
