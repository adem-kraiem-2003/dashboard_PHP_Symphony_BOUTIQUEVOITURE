<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261122105737 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE app_user (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME DEFAULT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, first_name VARCHAR(80) NOT NULL, last_name VARCHAR(80) NOT NULL, phone VARCHAR(20) DEFAULT NULL, is_verified TINYINT DEFAULT 0 NOT NULL, is_active TINYINT DEFAULT 1 NOT NULL, last_login_at DATETIME DEFAULT NULL, UNIQUE INDEX UNIQ_88BDF3E9E7927C74 (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE brand (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(80) NOT NULL, slug VARCHAR(100) NOT NULL, logo_filename VARCHAR(255) DEFAULT NULL, is_active TINYINT DEFAULT 1 NOT NULL, UNIQUE INDEX UNIQ_1C52F9585E237E06 (name), UNIQUE INDEX UNIQ_1C52F958989D9B62 (slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE car_listing (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME DEFAULT NULL, title VARCHAR(160) NOT NULL, slug VARCHAR(190) NOT NULL, description LONGTEXT NOT NULL, price INT NOT NULL, currency CHAR(3) DEFAULT \'TND\' NOT NULL, year SMALLINT NOT NULL, mileage INT NOT NULL, fuel_type VARCHAR(20) NOT NULL, transmission VARCHAR(20) NOT NULL, body_type VARCHAR(20) NOT NULL, vehicle_condition VARCHAR(10) NOT NULL, seller_type VARCHAR(10) NOT NULL, color VARCHAR(40) DEFAULT NULL, doors SMALLINT DEFAULT NULL, seats SMALLINT DEFAULT NULL, engine_displacement INT DEFAULT NULL, horse_power SMALLINT DEFAULT NULL, fiscal_horse_power SMALLINT DEFAULT NULL, region VARCHAR(80) DEFAULT NULL, city VARCHAR(80) NOT NULL, contact_phone VARCHAR(20) DEFAULT NULL, status VARCHAR(20) NOT NULL, view_count INT UNSIGNED DEFAULT 0 NOT NULL, published_at DATETIME DEFAULT NULL, sold_at DATETIME DEFAULT NULL, expires_at DATETIME DEFAULT NULL, owner_id INT NOT NULL, car_model_id INT NOT NULL, INDEX idx_listing_status_published (status, published_at), INDEX idx_listing_status_price (status, price), INDEX IDX_98ABB3087E3C61F9 (owner_id), INDEX IDX_98ABB308F64382E3 (car_model_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE car_model (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(80) NOT NULL, slug VARCHAR(100) NOT NULL, is_active TINYINT DEFAULT 1 NOT NULL, brand_id INT NOT NULL, UNIQUE INDEX uniq_car_model_brand_slug (brand_id, slug), INDEX IDX_83EF70E44F5D008 (brand_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE conversation (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, last_message_at DATETIME NOT NULL, buyer_last_read_at DATETIME DEFAULT NULL, seller_last_read_at DATETIME DEFAULT NULL, listing_id INT DEFAULT NULL, buyer_id INT NOT NULL, seller_id INT NOT NULL, INDEX idx_conversation_buyer_last (buyer_id, last_message_at), INDEX idx_conversation_seller_last (seller_id, last_message_at), UNIQUE INDEX uniq_conversation_listing_buyer (listing_id, buyer_id), INDEX IDX_8A8E26E9D4619D1A (listing_id), INDEX IDX_8A8E26E96C755722 (buyer_id), INDEX IDX_8A8E26E98DE820D9 (seller_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE dealer_profile (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME DEFAULT NULL, company_name VARCHAR(150) NOT NULL, slug VARCHAR(170) NOT NULL, description LONGTEXT DEFAULT NULL, phone VARCHAR(20) NOT NULL, contact_email VARCHAR(180) DEFAULT NULL, website VARCHAR(255) DEFAULT NULL, address VARCHAR(255) DEFAULT NULL, city VARCHAR(80) NOT NULL, tax_identifier VARCHAR(30) DEFAULT NULL, logo_filename VARCHAR(255) DEFAULT NULL, verified_at DATETIME DEFAULT NULL, owner_id INT NOT NULL, UNIQUE INDEX UNIQ_C789845C989D9B62 (slug), UNIQUE INDEX UNIQ_C789845C7E3C61F9 (owner_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE favorite (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, user_id INT NOT NULL, listing_id INT NOT NULL, UNIQUE INDEX uniq_favorite_user_listing (user_id, listing_id), INDEX IDX_68C58ED9A76ED395 (user_id), INDEX IDX_68C58ED9D4619D1A (listing_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE listing_image (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, filename VARCHAR(255) NOT NULL, position SMALLINT UNSIGNED DEFAULT 0 NOT NULL, is_main TINYINT DEFAULT 0 NOT NULL, listing_id INT NOT NULL, UNIQUE INDEX UNIQ_33D3DCD33C0BE965 (filename), INDEX idx_listing_image_position (listing_id, position), INDEX IDX_33D3DCD3D4619D1A (listing_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE listing_moderation_log (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, previous_status VARCHAR(20) NOT NULL, new_status VARCHAR(20) NOT NULL, comment LONGTEXT DEFAULT NULL, listing_id INT NOT NULL, actor_id INT DEFAULT NULL, INDEX idx_moderation_log_listing (listing_id, created_at), INDEX IDX_BF25D1F1D4619D1A (listing_id), INDEX IDX_BF25D1F110DAF24A (actor_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE message (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, content LONGTEXT NOT NULL, conversation_id INT NOT NULL, sender_id INT NOT NULL, INDEX idx_message_conversation_created (conversation_id, created_at), INDEX IDX_B6BD307F9AC0396 (conversation_id), INDEX IDX_B6BD307FF624B39D (sender_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE report (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, reason VARCHAR(30) NOT NULL, details LONGTEXT DEFAULT NULL, status VARCHAR(20) NOT NULL, handled_at DATETIME DEFAULT NULL, resolution_note LONGTEXT DEFAULT NULL, listing_id INT NOT NULL, reporter_id INT DEFAULT NULL, handled_by_id INT DEFAULT NULL, INDEX idx_report_status_created (status, created_at), INDEX IDX_C42F7784D4619D1A (listing_id), INDEX IDX_C42F7784E1CFE6F5 (reporter_id), INDEX IDX_C42F7784FE65AF40 (handled_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE car_listing ADD CONSTRAINT FK_98ABB3087E3C61F9 FOREIGN KEY (owner_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE car_listing ADD CONSTRAINT FK_98ABB308F64382E3 FOREIGN KEY (car_model_id) REFERENCES car_model (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE car_model ADD CONSTRAINT FK_83EF70E44F5D008 FOREIGN KEY (brand_id) REFERENCES brand (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE conversation ADD CONSTRAINT FK_8A8E26E9D4619D1A FOREIGN KEY (listing_id) REFERENCES car_listing (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE conversation ADD CONSTRAINT FK_8A8E26E96C755722 FOREIGN KEY (buyer_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE conversation ADD CONSTRAINT FK_8A8E26E98DE820D9 FOREIGN KEY (seller_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE dealer_profile ADD CONSTRAINT FK_C789845C7E3C61F9 FOREIGN KEY (owner_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE favorite ADD CONSTRAINT FK_68C58ED9A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE favorite ADD CONSTRAINT FK_68C58ED9D4619D1A FOREIGN KEY (listing_id) REFERENCES car_listing (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE listing_image ADD CONSTRAINT FK_33D3DCD3D4619D1A FOREIGN KEY (listing_id) REFERENCES car_listing (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE listing_moderation_log ADD CONSTRAINT FK_BF25D1F1D4619D1A FOREIGN KEY (listing_id) REFERENCES car_listing (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE listing_moderation_log ADD CONSTRAINT FK_BF25D1F110DAF24A FOREIGN KEY (actor_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE message ADD CONSTRAINT FK_B6BD307F9AC0396 FOREIGN KEY (conversation_id) REFERENCES conversation (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE message ADD CONSTRAINT FK_B6BD307FF624B39D FOREIGN KEY (sender_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT FK_C42F7784D4619D1A FOREIGN KEY (listing_id) REFERENCES car_listing (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT FK_C42F7784E1CFE6F5 FOREIGN KEY (reporter_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT FK_C42F7784FE65AF40 FOREIGN KEY (handled_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE car_listing DROP FOREIGN KEY FK_98ABB3087E3C61F9');
        $this->addSql('ALTER TABLE car_listing DROP FOREIGN KEY FK_98ABB308F64382E3');
        $this->addSql('ALTER TABLE car_model DROP FOREIGN KEY FK_83EF70E44F5D008');
        $this->addSql('ALTER TABLE conversation DROP FOREIGN KEY FK_8A8E26E9D4619D1A');
        $this->addSql('ALTER TABLE conversation DROP FOREIGN KEY FK_8A8E26E96C755722');
        $this->addSql('ALTER TABLE conversation DROP FOREIGN KEY FK_8A8E26E98DE820D9');
        $this->addSql('ALTER TABLE dealer_profile DROP FOREIGN KEY FK_C789845C7E3C61F9');
        $this->addSql('ALTER TABLE favorite DROP FOREIGN KEY FK_68C58ED9A76ED395');
        $this->addSql('ALTER TABLE favorite DROP FOREIGN KEY FK_68C58ED9D4619D1A');
        $this->addSql('ALTER TABLE listing_image DROP FOREIGN KEY FK_33D3DCD3D4619D1A');
        $this->addSql('ALTER TABLE listing_moderation_log DROP FOREIGN KEY FK_BF25D1F1D4619D1A');
        $this->addSql('ALTER TABLE listing_moderation_log DROP FOREIGN KEY FK_BF25D1F110DAF24A');
        $this->addSql('ALTER TABLE message DROP FOREIGN KEY FK_B6BD307F9AC0396');
        $this->addSql('ALTER TABLE message DROP FOREIGN KEY FK_B6BD307FF624B39D');
        $this->addSql('ALTER TABLE report DROP FOREIGN KEY FK_C42F7784D4619D1A');
        $this->addSql('ALTER TABLE report DROP FOREIGN KEY FK_C42F7784E1CFE6F5');
        $this->addSql('ALTER TABLE report DROP FOREIGN KEY FK_C42F7784FE65AF40');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE brand');
        $this->addSql('DROP TABLE car_listing');
        $this->addSql('DROP TABLE car_model');
        $this->addSql('DROP TABLE conversation');
        $this->addSql('DROP TABLE dealer_profile');
        $this->addSql('DROP TABLE favorite');
        $this->addSql('DROP TABLE listing_image');
        $this->addSql('DROP TABLE listing_moderation_log');
        $this->addSql('DROP TABLE message');
        $this->addSql('DROP TABLE report');
    }
}
