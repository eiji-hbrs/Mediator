<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203104808 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute la marque (brand) et le sous-type (instrument_type) sur product, avec remplissage des lignes existantes avant le passage en NOT NULL (ADR 0002).';
    }

    public function up(Schema $schema): void
    {
        // 1. Colonnes ajoutées nullables pour accepter une table non vide.
        $this->addSql('ALTER TABLE product ADD instrument_type VARCHAR(30) DEFAULT NULL, ADD brand VARCHAR(80) DEFAULT NULL');

        // 2. Remplissage des lignes existantes.
        $this->addSql("UPDATE product SET brand = 'À renseigner'");
        $this->addSql("UPDATE product SET instrument_type = CASE instrument_family
            WHEN 'lyre' THEN 'lyre_7_cordes'
            WHEN 'ukulele' THEN 'ukulele_soprano'
            WHEN 'luth' THEN 'luth_renaissance'
            WHEN 'harpe' THEN 'harpe_celtique'
            ELSE instrument_family
        END");

        // 3. Passage en NOT NULL (aligné sur le mapping Doctrine).
        $this->addSql('ALTER TABLE product CHANGE instrument_type instrument_type VARCHAR(30) NOT NULL, CHANGE brand brand VARCHAR(80) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product DROP instrument_type, DROP brand');
    }
}
