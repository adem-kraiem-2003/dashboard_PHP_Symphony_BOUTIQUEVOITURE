<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261124220422 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE app_user (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, first_name VARCHAR(80) NOT NULL, last_name VARCHAR(80) NOT NULL, phone VARCHAR(20) DEFAULT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_88BDF3E9E7927C74 (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE brand (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(80) NOT NULL, slug VARCHAR(100) NOT NULL, logo_filename VARCHAR(255) DEFAULT NULL, is_active TINYINT DEFAULT 1 NOT NULL, UNIQUE INDEX UNIQ_1C52F9585E237E06 (name), UNIQUE INDEX UNIQ_1C52F958989D9B62 (slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE car_listing (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(160) NOT NULL, slug VARCHAR(190) NOT NULL, description LONGTEXT NOT NULL, price INT NOT NULL, year SMALLINT NOT NULL, mileage INT NOT NULL, fuel_type VARCHAR(20) NOT NULL, transmission VARCHAR(20) NOT NULL, body_type VARCHAR(20) NOT NULL, vehicle_condition VARCHAR(10) NOT NULL, color VARCHAR(40) DEFAULT NULL, doors SMALLINT DEFAULT NULL, seats SMALLINT DEFAULT NULL, engine_displacement INT DEFAULT NULL, horse_power SMALLINT DEFAULT NULL, fiscal_horse_power SMALLINT DEFAULT NULL, region VARCHAR(80) DEFAULT NULL, city VARCHAR(80) NOT NULL, contact_phone VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL, refusal_comment LONGTEXT DEFAULT NULL, view_count INT UNSIGNED DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, published_at DATETIME DEFAULT NULL, owner_id INT NOT NULL, car_model_id INT NOT NULL, INDEX IDX_98ABB3087E3C61F9 (owner_id), INDEX IDX_98ABB308F64382E3 (car_model_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE car_model (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(80) NOT NULL, slug VARCHAR(100) NOT NULL, is_active TINYINT DEFAULT 1 NOT NULL, brand_id INT NOT NULL, UNIQUE INDEX uniq_car_model_brand_slug (brand_id, slug), INDEX IDX_83EF70E44F5D008 (brand_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE listing_image (id INT AUTO_INCREMENT NOT NULL, filename VARCHAR(255) NOT NULL, position SMALLINT UNSIGNED DEFAULT 0 NOT NULL, is_main TINYINT DEFAULT 0 NOT NULL, listing_id INT NOT NULL, UNIQUE INDEX UNIQ_33D3DCD33C0BE965 (filename), INDEX IDX_33D3DCD3D4619D1A (listing_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE car_listing ADD CONSTRAINT FK_98ABB3087E3C61F9 FOREIGN KEY (owner_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE car_listing ADD CONSTRAINT FK_98ABB308F64382E3 FOREIGN KEY (car_model_id) REFERENCES car_model (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE car_model ADD CONSTRAINT FK_83EF70E44F5D008 FOREIGN KEY (brand_id) REFERENCES brand (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE listing_image ADD CONSTRAINT FK_33D3DCD3D4619D1A FOREIGN KEY (listing_id) REFERENCES car_listing (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE car_listing DROP FOREIGN KEY FK_98ABB3087E3C61F9');
        $this->addSql('ALTER TABLE car_listing DROP FOREIGN KEY FK_98ABB308F64382E3');
        $this->addSql('ALTER TABLE car_model DROP FOREIGN KEY FK_83EF70E44F5D008');
        $this->addSql('ALTER TABLE listing_image DROP FOREIGN KEY FK_33D3DCD3D4619D1A');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE brand');
        $this->addSql('DROP TABLE car_listing');
        $this->addSql('DROP TABLE car_model');
        $this->addSql('DROP TABLE listing_image');
    }
}
