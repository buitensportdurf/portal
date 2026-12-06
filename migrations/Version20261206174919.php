<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261206174919 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remember how accounts were activated, and link them to a Conscribo relation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD conscribo_code VARCHAR(32) DEFAULT NULL, ADD activated_at DATETIME DEFAULT NULL, ADD activated_by VARCHAR(16) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user DROP conscribo_code, DROP activated_at, DROP activated_by');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
