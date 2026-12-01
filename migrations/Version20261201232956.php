<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201232956 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add remember_me_token: a row per device a member stays logged in on';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE remember_me_token (series VARCHAR(88) NOT NULL COLLATE `ascii_bin`, token_hash VARCHAR(64) NOT NULL, digest VARCHAR(255) DEFAULT NULL, last_used DATETIME NOT NULL, user_agent VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, previous_token_hash VARCHAR(64) DEFAULT NULL, rotated_at DATETIME DEFAULT NULL, user_id BINARY(16) NOT NULL, INDEX IDX_89FEBAD0EF6CA744 (last_used), INDEX IDX_89FEBAD0A76ED395 (user_id), PRIMARY KEY (series)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE remember_me_token ADD CONSTRAINT FK_89FEBAD0A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE remember_me_token DROP FOREIGN KEY ');
        $this->addSql('DROP TABLE remember_me_token');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
