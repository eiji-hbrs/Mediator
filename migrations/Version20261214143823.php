<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Langue de la commande (ADR 0005 D10) : colonne customer_order.locale.
 * Non destructive : les commandes existantes reçoivent « fr » (langue du site avant la traduction),
 * puis le défaut est retiré (le mapping n'en porte pas : la valeur est toujours fournie par l'entité).
 */
final class Version20261214143823 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Langue de la commande : colonne customer_order.locale (existantes : fr)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE customer_order ADD locale VARCHAR(5) NOT NULL DEFAULT 'fr'");
        $this->addSql('ALTER TABLE customer_order CHANGE locale locale VARCHAR(5) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer_order DROP locale');
    }
}
