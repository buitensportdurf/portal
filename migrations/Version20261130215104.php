<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Readable event links (/event/{slug}): a slug per event and series, the slugs they used to have,
 * and the series a detached event came from. Existing events get their slug from app:events:assign-slugs, which runs on every deploy.
 */
final class Version20261130215104 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add event and series slugs, retired_slug and event.detached_from';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE retired_slug (id INT AUTO_INCREMENT NOT NULL, slug VARCHAR(100) NOT NULL, retired_at DATETIME NOT NULL, event_id INT DEFAULT NULL, recurring_event_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_3A4155E4989D9B62 (slug), INDEX IDX_3A4155E471F7E88B (event_id), INDEX IDX_3A4155E4E54B259A (recurring_event_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE retired_slug ADD CONSTRAINT FK_3A4155E471F7E88B FOREIGN KEY (event_id) REFERENCES event (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE retired_slug ADD CONSTRAINT FK_3A4155E4E54B259A FOREIGN KEY (recurring_event_id) REFERENCES recurring_event (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE event ADD slug VARCHAR(100) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_3BAE0AA7989D9B62 ON event (slug)');
        $this->addSql('ALTER TABLE recurring_event ADD slug VARCHAR(100) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_51B1C7F8989D9B62 ON recurring_event (slug)');
        $this->addSql('ALTER TABLE event ADD detached_from_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE event ADD CONSTRAINT FK_3BAE0AA7BAEA7FBE FOREIGN KEY (detached_from_id) REFERENCES recurring_event (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_3BAE0AA7BAEA7FBE ON event (detached_from_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event DROP FOREIGN KEY FK_3BAE0AA7BAEA7FBE');
        $this->addSql('DROP INDEX IDX_3BAE0AA7BAEA7FBE ON event');
        $this->addSql('ALTER TABLE event DROP detached_from_id');
        $this->addSql('ALTER TABLE retired_slug DROP FOREIGN KEY FK_3A4155E471F7E88B');
        $this->addSql('ALTER TABLE retired_slug DROP FOREIGN KEY FK_3A4155E4E54B259A');
        $this->addSql('DROP TABLE retired_slug');
        $this->addSql('DROP INDEX UNIQ_3BAE0AA7989D9B62 ON event');
        $this->addSql('ALTER TABLE event DROP slug');
        $this->addSql('DROP INDEX UNIQ_51B1C7F8989D9B62 ON recurring_event');
        $this->addSql('ALTER TABLE recurring_event DROP slug');
    }
}
