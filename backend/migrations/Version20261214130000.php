<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Prepare logical account deletion and session security version.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD deleted_at DATETIME DEFAULT NULL, ADD deleted_by INT DEFAULT NULL, ADD security_version INT DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Account deletion and session security metadata must not be discarded.');
    }
}
