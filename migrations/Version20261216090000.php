<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the day an account was last used, starting from the devices that are logged in';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD last_active_on DATE DEFAULT NULL');
        $this->addSql('UPDATE user u JOIN (SELECT user_id, MAX(last_used) AS last_used FROM remember_me_token GROUP BY user_id) t ON t.user_id = u.id SET u.last_active_on = DATE(t.last_used)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user DROP last_active_on');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
