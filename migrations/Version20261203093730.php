<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261203093730 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schéma initial : tables user, product, customer_order et order_item (UUID en BINARY(16), montants en INT UNSIGNED, clés étrangères et index).';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE customer_order (id BINARY(16) NOT NULL, reference VARCHAR(20) NOT NULL, customer_email VARCHAR(180) NOT NULL, status VARCHAR(20) NOT NULL, total_in_cents INT UNSIGNED NOT NULL, payment_provider VARCHAR(30) DEFAULT NULL, payment_reference VARCHAR(255) DEFAULT NULL, paid_at DATETIME DEFAULT NULL, version INT DEFAULT 1 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, shipping_full_name VARCHAR(150) NOT NULL, shipping_street VARCHAR(255) NOT NULL, shipping_postal_code VARCHAR(20) NOT NULL, shipping_city VARCHAR(100) NOT NULL, shipping_country_code CHAR(2) NOT NULL, shipping_street_complement VARCHAR(255) DEFAULT NULL, customer_id BINARY(16) NOT NULL, UNIQUE INDEX UNIQ_3B1CE6A3AEA34913 (reference), INDEX idx_order_customer_created (customer_id, created_at), INDEX idx_order_status (status), INDEX IDX_3B1CE6A39395C3F3 (customer_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE order_item (id BINARY(16) NOT NULL, product_name VARCHAR(150) NOT NULL, product_image VARCHAR(255) DEFAULT NULL, unit_price_in_cents INT UNSIGNED NOT NULL, quantity INT UNSIGNED NOT NULL, order_id BINARY(16) NOT NULL, product_id BINARY(16) DEFAULT NULL, INDEX IDX_52EA1F098D9F6D38 (order_id), INDEX IDX_52EA1F094584665A (product_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE product (id BINARY(16) NOT NULL, name VARCHAR(150) NOT NULL, slug VARCHAR(170) NOT NULL, description LONGTEXT NOT NULL, instrument_family VARCHAR(30) NOT NULL, price_in_cents INT UNSIGNED NOT NULL, stock INT UNSIGNED DEFAULT 0 NOT NULL, image_filename VARCHAR(255) DEFAULT NULL, is_active TINYINT DEFAULT 1 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_product_active_family (is_active, instrument_family), INDEX idx_product_created_at (created_at), INDEX idx_product_slug (slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user (id BINARY(16) NOT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_8D93D649E7927C74 (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE customer_order ADD CONSTRAINT FK_3B1CE6A39395C3F3 FOREIGN KEY (customer_id) REFERENCES user (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE order_item ADD CONSTRAINT FK_52EA1F098D9F6D38 FOREIGN KEY (order_id) REFERENCES customer_order (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE order_item ADD CONSTRAINT FK_52EA1F094584665A FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE customer_order DROP FOREIGN KEY FK_3B1CE6A39395C3F3');
        $this->addSql('ALTER TABLE order_item DROP FOREIGN KEY FK_52EA1F098D9F6D38');
        $this->addSql('ALTER TABLE order_item DROP FOREIGN KEY FK_52EA1F094584665A');
        $this->addSql('DROP TABLE customer_order');
        $this->addSql('DROP TABLE order_item');
        $this->addSql('DROP TABLE product');
        $this->addSql('DROP TABLE user');
    }
}
