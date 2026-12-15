<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261215160000 extends AbstractMigration {
 public function getDescription(): string { return 'Create need request domain tables'; }
 public function isTransactional(): bool { return false; }
 public function up(Schema $schema): void {
  $this->addSql("CREATE TABLE need_request (id INT AUTO_INCREMENT NOT NULL, reference VARCHAR(24) DEFAULT NULL, requester_id INT NOT NULL, department_id INT NOT NULL, project_id INT NOT NULL, project_manager_id INT DEFAULT NULL, beneficiary_user_id INT DEFAULT NULL, project_manager_name VARCHAR(200) DEFAULT NULL, beneficiary VARCHAR(200) NOT NULL, accounting_code VARCHAR(80) DEFAULT NULL, status VARCHAR(32) NOT NULL, known_total DECIMAL(18,2) NOT NULL, amount_complete TINYINT NOT NULL, snapshot JSON DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, submitted_at DATETIME DEFAULT NULL, processed_at DATETIME DEFAULT NULL, version INT NOT NULL DEFAULT 1, UNIQUE INDEX UNIQ_8789ED14AEA34913 (reference), INDEX IDX_8789ED14ED442CF4 (requester_id), INDEX IDX_8789ED14AE80F5DF (department_id), INDEX IDX_8789ED14166D1F9C (project_id), INDEX IDX_8789ED1460984F51 (project_manager_id), INDEX IDX_8789ED147AB7863F (beneficiary_user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB");
  $this->addSql("CREATE TABLE need_request_item (id INT AUTO_INCREMENT NOT NULL, request_id INT NOT NULL, designation VARCHAR(500) NOT NULL, quantity DECIMAL(10,3) NOT NULL, unit VARCHAR(40) NOT NULL, unit_price DECIMAL(12,2) DEFAULT NULL, total_amount DECIMAL(18,2) DEFAULT NULL, position INT NOT NULL, INDEX IDX_696DD321427EB8A5 (request_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB");
  $this->addSql("CREATE TABLE need_request_attachment (id INT AUTO_INCREMENT NOT NULL, request_id INT NOT NULL, item_id INT DEFAULT NULL, original_name VARCHAR(255) NOT NULL, storage_key VARCHAR(64) NOT NULL, mime_type VARCHAR(120) NOT NULL, size_bytes INT NOT NULL, uploaded_by_id INT NOT NULL, created_at DATETIME NOT NULL, INDEX IDX_552F229C427EB8A5 (request_id), INDEX IDX_552F229C126F525E (item_id), UNIQUE INDEX UNIQ_552F229C111795A5 (storage_key), INDEX IDX_552F229CA2B28FE8 (uploaded_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB");
  $this->addSql("CREATE TABLE need_request_sequence (year INT NOT NULL, last_number INT NOT NULL, PRIMARY KEY (year)) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB");
  $this->addSql("ALTER TABLE need_request ADD CONSTRAINT FK_8789ED14ED442CF4 FOREIGN KEY (requester_id) REFERENCES app_user (id) ON DELETE RESTRICT");
  $this->addSql("ALTER TABLE need_request ADD CONSTRAINT FK_8789ED14AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE RESTRICT");
  $this->addSql("ALTER TABLE need_request ADD CONSTRAINT FK_8789ED14166D1F9C FOREIGN KEY (project_id) REFERENCES project (id) ON DELETE RESTRICT");
  $this->addSql("ALTER TABLE need_request ADD CONSTRAINT FK_8789ED1460984F51 FOREIGN KEY (project_manager_id) REFERENCES app_user (id) ON DELETE RESTRICT");
  $this->addSql("ALTER TABLE need_request ADD CONSTRAINT FK_8789ED147AB7863F FOREIGN KEY (beneficiary_user_id) REFERENCES app_user (id) ON DELETE RESTRICT");
  $this->addSql("ALTER TABLE need_request_item ADD CONSTRAINT FK_696DD321427EB8A5 FOREIGN KEY (request_id) REFERENCES need_request (id) ON DELETE RESTRICT");
  $this->addSql("ALTER TABLE need_request_attachment ADD CONSTRAINT FK_552F229C427EB8A5 FOREIGN KEY (request_id) REFERENCES need_request (id) ON DELETE RESTRICT");
  $this->addSql("ALTER TABLE need_request_attachment ADD CONSTRAINT FK_552F229C126F525E FOREIGN KEY (item_id) REFERENCES need_request_item (id) ON DELETE RESTRICT");
  $this->addSql("ALTER TABLE need_request_attachment ADD CONSTRAINT FK_552F229CA2B28FE8 FOREIGN KEY (uploaded_by_id) REFERENCES app_user (id) ON DELETE RESTRICT");
 }
 public function down(Schema $schema): void { $this->throwIrreversibleMigrationException(); }
}
