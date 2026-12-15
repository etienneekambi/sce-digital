<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261215120000 extends AbstractMigration {
 public function getDescription(): string { return 'Add referential administration permission'; }
 public function up(Schema $schema): void {
  $this->addSql("INSERT INTO permission (code,label,category) VALUES ('referential.manage','Gérer les référentiels métier','administration')");
  $this->addSql("INSERT INTO role_permission (role,permission_id) SELECT 'ROLE_ADMIN',id FROM permission WHERE code='referential.manage'");
  $this->addSql("UPDATE permission SET revision=revision+1 WHERE code='permission.manage'");
 }
 public function down(Schema $schema): void { $this->throwIrreversibleMigrationException(); }
}
