<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261206172138 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remember confirmed signups and accounts switched off by the membership check';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD email_confirmed_at DATETIME DEFAULT NULL, ADD membership_ended_at DATETIME DEFAULT NULL, ADD membership_check_exempt TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user DROP email_confirmed_at, DROP membership_ended_at, DROP membership_check_exempt');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
