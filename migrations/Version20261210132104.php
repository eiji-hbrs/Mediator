<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Fiche produit enrichie (ADR 0004) : table product_image et nouveaux champs de product.
 * Non destructive : les produits existants reçoivent une référence (HEX de l'UUID, 32 caractères
 * majuscules, conforme au format de l'entité) et des listes JSON vides.
 */
final class Version20261210132104 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Fiche produit enrichie : table product_image, référence, accroche, origine, points forts et caractéristiques de product';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE product_image (id BINARY(16) NOT NULL, image_filename VARCHAR(255) NOT NULL, alt VARCHAR(150) DEFAULT NULL, position SMALLINT UNSIGNED NOT NULL, updated_at DATETIME NOT NULL, product_id BINARY(16) NOT NULL, INDEX idx_product_image_position (product_id, position), INDEX IDX_64617F034584665A (product_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE product_image ADD CONSTRAINT FK_64617F034584665A FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE product ADD reference VARCHAR(32) DEFAULT NULL, ADD summary VARCHAR(200) DEFAULT NULL, ADD origin VARCHAR(120) DEFAULT NULL, ADD highlights JSON DEFAULT NULL, ADD specifications JSON DEFAULT NULL');
        $this->addSql("UPDATE product SET reference = UPPER(HEX(id)), highlights = '[]', specifications = '[]'");
        $this->addSql('ALTER TABLE product CHANGE reference reference VARCHAR(32) NOT NULL, CHANGE highlights highlights JSON NOT NULL, CHANGE specifications specifications JSON NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_product_reference ON product (reference)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product_image DROP FOREIGN KEY FK_64617F034584665A');
        $this->addSql('DROP TABLE product_image');
        $this->addSql('DROP INDEX uniq_product_reference ON product');
        $this->addSql('ALTER TABLE product DROP reference, DROP summary, DROP origin, DROP highlights, DROP specifications');
    }
}
