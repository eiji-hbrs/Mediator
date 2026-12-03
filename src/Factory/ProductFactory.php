<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Product;
use App\Enum\InstrumentFamily;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Prix en centimes (int), jamais de float. Le slug est dérivé du nom par l'entité.
 *
 * @extends PersistentObjectFactory<Product>
 */
final class ProductFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Product::class;
    }

    /** @return array<string, mixed> */
    protected function defaults(): array|callable
    {
        $famille = self::faker()->randomElement(InstrumentFamily::cases());

        return [
            'name' => sprintf('%s modèle %s', $famille->label(), strtoupper(self::faker()->bothify('??-##'))),
            'description' => 'Instrument de démonstration, '.self::faker()->numberBetween(4, 22).' cordes, finition soignée.',
            'instrumentFamily' => $famille,
            'priceInCents' => self::faker()->numberBetween(4900, 150000),
            'stock' => self::faker()->numberBetween(1, 25),
            'imageFilename' => null,
            'isActive' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->with(['isActive' => false]);
    }

    public function outOfStock(): static
    {
        return $this->with(['stock' => 0]);
    }
}
