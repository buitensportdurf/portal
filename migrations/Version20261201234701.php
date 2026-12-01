<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201234701 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add push_subscription and user.enabled_push';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE push_subscription (id INT AUTO_INCREMENT NOT NULL, endpoint_hash VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, endpoint LONGTEXT NOT NULL, public_key VARCHAR(255) NOT NULL, auth_token VARCHAR(255) NOT NULL, content_encoding VARCHAR(20) NOT NULL, user_agent VARCHAR(255) DEFAULT NULL, user_id BINARY(16) NOT NULL, device_series VARCHAR(88) DEFAULT NULL COLLATE `ascii_bin`, UNIQUE INDEX UNIQ_562830F3867498CF (endpoint_hash), INDEX IDX_562830F3A76ED395 (user_id), INDEX IDX_562830F3E9007036 (device_series), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE push_subscription ADD CONSTRAINT FK_562830F3A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE push_subscription ADD CONSTRAINT FK_562830F3E9007036 FOREIGN KEY (device_series) REFERENCES remember_me_token (series) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user ADD enabled_push JSON DEFAULT \'[]\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE push_subscription DROP FOREIGN KEY ');
        $this->addSql('ALTER TABLE push_subscription DROP FOREIGN KEY ');
        $this->addSql('DROP TABLE push_subscription');
        $this->addSql('ALTER TABLE user DROP enabled_push');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
