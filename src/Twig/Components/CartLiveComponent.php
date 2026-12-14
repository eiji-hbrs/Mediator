<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\CartLine;
use App\Exception\CartException;
use App\Service\CartService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/** Page panier : lignes, quantités, suppression, vidage et sous-total en direct. */
#[AsLiveComponent('CartLive', template: 'components/CartLive.html.twig')]
final class CartLiveComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    /**
     * Quantités saisies, par UUID de produit (liées aux champs de saisie). Vide au départ : les champs affichent alors
     * la quantité rendue côté serveur ; le tableau est resynchronisé après chaque action.
     *
     * @var array<string, mixed>
     */
    #[LiveProp(writable: true, onUpdated: 'onQuantitiesUpdated')]
    public array $quantities = [];

    #[LiveProp]
    public ?string $message = null;

    public function __construct(
        private readonly CartService $cart,
        #[Autowire('%app.shipping_flat_fee_in_cents%')]
        private readonly int $shippingFlatFeeInCents,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** Frais de livraison forfaitaires (appliqués à toute commande non vide). */
    public function getShippingInCents(): int
    {
        return $this->shippingFlatFeeInCents;
    }

    public function getTotalInCents(): int
    {
        return $this->cart->getSubtotalInCents() + $this->shippingFlatFeeInCents;
    }

    /** @return list<CartLine> */
    public function getLines(): array
    {
        return $this->cart->getItems();
    }

    public function getSubtotalInCents(): int
    {
        return $this->cart->getSubtotalInCents();
    }

    public function getItemCount(): int
    {
        return $this->cart->count();
    }

    #[LiveAction]
    public function increment(#[LiveArg] string $id): void
    {
        $this->change($id, static fn (int $current): int => $current + 1);
    }

    #[LiveAction]
    public function decrement(#[LiveArg] string $id): void
    {
        $this->change($id, static fn (int $current): int => $current - 1);
    }

    #[LiveAction]
    public function remove(#[LiveArg] string $id): void
    {
        $this->message = null;
        if (Uuid::isValid($id)) {
            $this->cart->remove(Uuid::fromString($id));
        }

        $this->refresh();
    }

    #[LiveAction]
    public function clear(): void
    {
        $this->message = null;
        $this->cart->clear();
        $this->refresh();
    }

    /** Saisie directe d'une quantité : toute valeur différente de la quantité actuelle est appliquée. */
    public function onQuantitiesUpdated(): void
    {
        $this->message = null;
        $current = $this->currentQuantities();

        foreach ($this->quantities as $id => $value) {
            $wanted = filter_var($value, \FILTER_VALIDATE_INT);
            if (!\is_string($id) || false === $wanted || !isset($current[$id]) || $wanted === $current[$id]) {
                continue;
            }

            $this->apply($id, $wanted);
        }

        $this->refresh();
    }

    /** @param callable(int): int $compute */
    private function change(string $id, callable $compute): void
    {
        $this->message = null;
        $current = $this->currentQuantities();

        if (isset($current[$id])) {
            $this->apply($id, $compute($current[$id]));
        }

        $this->refresh();
    }

    private function apply(string $id, int $wanted): void
    {
        if (!Uuid::isValid($id)) {
            return;
        }

        $uuid = Uuid::fromString($id);
        try {
            $change = $this->cart->setQuantity($uuid, $wanted);
            if ($change->capped) {
                $this->message = $this->translator->trans('cart.message.capped', ['quantity' => $change->quantity]);
            }
        } catch (CartException $e) {
            $this->cart->remove($uuid);
            $this->message = $e->getTranslatableMessage()->trans($this->translator);
        }
    }

    private function refresh(): void
    {
        $this->syncQuantities();
        $this->emit('cart:updated');
    }

    private function syncQuantities(): void
    {
        $this->quantities = $this->currentQuantities();
    }

    /** @return array<string, int> */
    private function currentQuantities(): array
    {
        $quantities = [];
        foreach ($this->cart->getItems() as $line) {
            $quantities[$line->product->getId()->toRfc4122()] = $line->quantity;
        }

        return $quantities;
    }
}
