<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\ShippingAddress;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/** Aide de test : crée une commande « pending_payment » persistée à partir de produits de la base de test. */
trait SupportCommandeTrait
{
    /** @param array<string, mixed> $attributs */
    private function produitDeTest(int $stock = 5, array $attributs = []): Product
    {
        return ProductFactory::createOne($attributs + [
            'instrumentType' => InstrumentType::UkuleleSoprano,
            'priceInCents' => 20000,
            'stock' => $stock,
        ]);
    }

    /** Transport « async » de l'environnement de test (en mémoire). */
    private function fileAsync(): InMemoryTransport
    {
        return self::getContainer()->get('messenger.transport.async');
    }

    /** Nombre de messages de confirmation en attente dans la file asynchrone. */
    private function messagesEnFile(): int
    {
        return \count($this->fileAsync()->get());
    }

    /** Joue le travail du worker : traite chaque message en file (sans nouvelle tentative) puis le retire. */
    private function consommerFile(): void
    {
        $transport = $this->fileAsync();
        $bus = self::getContainer()->get(MessageBusInterface::class);
        foreach ($transport->get() as $envelope) {
            $bus->dispatch($envelope->with(new ReceivedStamp('async')));
            $transport->ack($envelope);
        }
    }

    /** @param list<array{0: Product, 1: int}> $lignes */
    private function commandeEnAttente(array $lignes): Order
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $order = new Order(
            UserFactory::createOne(),
            new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR', 'Bâtiment B'),
            990,
        );
        foreach ($lignes as [$produit, $quantite]) {
            $order->addItem(OrderItem::fromProduct($order, $produit, $quantite));
        }
        self::getContainer()->get('state_machine.order_process')->apply($order, 'submit');
        $em->persist($order);
        $em->flush();

        return $order;
    }
}
