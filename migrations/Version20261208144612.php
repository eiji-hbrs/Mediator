<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Étape 9 : forfait de livraison figé sur la commande et marque figée sur la ligne de commande (ADR 0003).
 */
final class Version20261208144612 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute customer_order.shipping_in_cents et order_item.product_brand (commande et snapshot, ADR 0003).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer_order ADD shipping_in_cents INT UNSIGNED NOT NULL');
        $this->addSql('ALTER TABLE order_item ADD product_brand VARCHAR(80) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer_order DROP shipping_in_cents');
        $this->addSql('ALTER TABLE order_item DROP product_brand');
    }
}
