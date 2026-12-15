<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261215100000 extends AbstractMigration {
 public function getDescription(): string { return 'Persistent permission revision'; }
 public function isTransactional(): bool { return false; }
 public function up(Schema $schema): void { $this->addSql('ALTER TABLE permission ADD revision BIGINT DEFAULT 0 NOT NULL'); }
 public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Permission revisions must not be discarded.'); }
}
