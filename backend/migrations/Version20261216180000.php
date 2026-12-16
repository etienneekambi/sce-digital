<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261216180000 extends AbstractMigration
{
    public function getDescription(): string { return 'Absence decision metadata and private complement attachment'; }
    public function isTransactional(): bool { return false; }
    public function up(Schema $schema): void { $this->addSql('ALTER TABLE absence_request_decision ADD metadata JSON DEFAULT NULL, ADD attachment_key VARCHAR(64) DEFAULT NULL, ADD attachment_name VARCHAR(255) DEFAULT NULL, ADD attachment_mime VARCHAR(100) DEFAULT NULL, ADD attachment_size INT DEFAULT NULL'); }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Restore verified backup to preserve decision history.'); }
}
