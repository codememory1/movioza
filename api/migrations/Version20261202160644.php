<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202160644 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create download analyses and replace download destination directories with storage locations.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE download_analyses (result JSON DEFAULT NULL, error TEXT DEFAULT NULL, status VARCHAR(32) NOT NULL, lease_token VARCHAR(32) DEFAULT NULL, lease_expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, started_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, completed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, failed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, download_id BIGINT NOT NULL, PRIMARY KEY (download_id))');
        $this->addSql('ALTER TABLE downloads ADD storage_key VARCHAR(32) NOT NULL');
        $this->addSql('ALTER TABLE downloads RENAME COLUMN destination_directory TO storage_path');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE download_analyses');
        $this->addSql('ALTER TABLE downloads DROP storage_key');
        $this->addSql('ALTER TABLE downloads RENAME COLUMN storage_path TO destination_directory');
    }
}
