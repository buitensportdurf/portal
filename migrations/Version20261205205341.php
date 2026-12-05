<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261205205341 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add a profile photo to users';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD photo_name VARCHAR(64) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user DROP photo_name');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
