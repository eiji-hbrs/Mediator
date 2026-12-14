<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

/**
 * Règles d'upload d'une image de produit (image principale et images de galerie) : source unique.
 * JPEG, PNG ou WebP, 2 Mo, 4000 × 4000 px et 16 Mpx au plus, fichier non corrompu.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class ProductImageFile extends Compound
{
    /** @param array<string, mixed> $options */
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\Image(
                maxSize: '2M',
                mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                maxWidth: 4000,
                maxHeight: 4000,
                maxPixels: 16_000_000,
                detectCorrupted: true,
                maxWidthMessage: 'product_image.width_max',
                maxHeightMessage: 'product_image.height_max',
                maxPixelsMessage: 'product_image.pixels_max',
                corruptedMessage: 'product_image.corrupted',
            ),
        ];
    }
}
