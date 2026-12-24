<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Former members become guests instead of switched-off accounts';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('UPDATE user SET guest = 1, enabled = 1 WHERE enabled = 0 AND membership_ended_at IS NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE user SET guest = 0, enabled = 0 WHERE guest = 1 AND membership_ended_at IS NOT NULL');
    }
}
