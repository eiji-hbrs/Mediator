<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Product;
use App\Enum\InstrumentType;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Prix en centimes (int), jamais de float. Le slug est dérivé du nom par l'entité ;
 * la famille est déduite du sous-type par `Product::setInstrumentType()`.
 *
 * @extends PersistentObjectFactory<Product>
 */
final class ProductFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Product::class;
    }

    /**
     * Marques de démonstration par sous-type (source : « Projet Mediator (TI Mika).txt »).
     *
     * @return list<string>
     */
    public static function brandsFor(InstrumentType $type): array
    {
        return match ($type) {
            InstrumentType::Lyre4Cordes, InstrumentType::Lyre7Cordes, InstrumentType::Lyre8Cordes => ['Choroi', 'Auris', 'Gartner'],
            InstrumentType::UkuleleSoprano, InstrumentType::UkuleleConcert, InstrumentType::UkuleleTenor, InstrumentType::UkuleleBaryton => ['Kala', 'Ohana', 'Flight'],
            InstrumentType::LuthMedieval, InstrumentType::LuthRenaissance, InstrumentType::LuthBaroque => ['Muzikkon', 'Roosebeck', 'Le Luth Doré'],
            InstrumentType::GuitareClassique => ['Alhambra', 'Ortega', 'Hanika'],
            InstrumentType::GuitareElectrique => ['Fender', 'Gibson', 'Schecter'],
            InstrumentType::Basse => ['Fender', 'Music Man'],
            InstrumentType::HarpeClassique => ['Camac', 'Salvi Harps'],
            InstrumentType::HarpeCeltique => ['Camac', 'Dusty Strings'],
            InstrumentType::HarpeChromatique => ['Camac', 'Pleyel'],
        };
    }

    /** @return array<string, mixed> */
    protected function defaults(): array|callable
    {
        $type = self::faker()->randomElement(InstrumentType::cases());

        return [
            'name' => sprintf('%s modèle %s', $type->label(), strtoupper(self::faker()->bothify('??-##'))),
            'description' => 'Instrument de démonstration, '.self::faker()->numberBetween(4, 22).' cordes, finition soignée.',
            'instrumentType' => $type,
            'brand' => self::faker()->randomElement(self::brandsFor($type)),
            'priceInCents' => self::faker()->numberBetween(4900, 150000),
            'stock' => self::faker()->numberBetween(1, 25),
            // Référence unique (10 caractères hexadécimaux aléatoires) ; listes vides par défaut.
            'reference' => 'TST-'.strtoupper(bin2hex(random_bytes(5))),
            'summary' => null,
            'origin' => null,
            'highlights' => [],
            'specifications' => [],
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
