<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203112500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add simple car orders and account activation.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD is_active TINYINT(1) DEFAULT 1 NOT NULL');
        $this->addSql('CREATE TABLE car_order (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, buyer_id INT NOT NULL, listing_id INT NOT NULL, INDEX IDX_CAR_ORDER_BUYER (buyer_id), INDEX IDX_CAR_ORDER_LISTING (listing_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE car_order ADD CONSTRAINT FK_CAR_ORDER_BUYER FOREIGN KEY (buyer_id) REFERENCES app_user (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE car_order ADD CONSTRAINT FK_CAR_ORDER_LISTING FOREIGN KEY (listing_id) REFERENCES car_listing (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE car_order DROP FOREIGN KEY FK_CAR_ORDER_BUYER');
        $this->addSql('ALTER TABLE car_order DROP FOREIGN KEY FK_CAR_ORDER_LISTING');
        $this->addSql('DROP TABLE car_order');
        $this->addSql('ALTER TABLE app_user DROP is_active');
    }
}
