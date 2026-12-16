<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261216044459 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE absence_holiday (day DATE NOT NULL, label VARCHAR(180) NOT NULL, PRIMARY KEY (day)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE absence_request (id INT AUTO_INCREMENT NOT NULL, reference VARCHAR(24) NOT NULL, type VARCHAR(8) NOT NULL, reason LONGTEXT NOT NULL, comment LONGTEXT DEFAULT NULL, starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL, resume_at DATETIME NOT NULL, working_days INT DEFAULT NULL, duration_minutes INT DEFAULT NULL, status VARCHAR(32) NOT NULL, validation_step INT NOT NULL, snapshot JSON NOT NULL, submitted_at DATETIME NOT NULL, processed_at DATETIME DEFAULT NULL, version INT DEFAULT 1 NOT NULL, requester_id INT NOT NULL, department_id INT NOT NULL, UNIQUE INDEX UNIQ_F211AA17AEA34913 (reference), INDEX idx_absence_owner_period (requester_id, starts_at, ends_at), INDEX idx_absence_queue (status, validation_step, submitted_at), INDEX IDX_F211AA17ED442CF4 (requester_id), INDEX IDX_F211AA17AE80F5DF (department_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE absence_request_attachment (id INT AUTO_INCREMENT NOT NULL, original_name VARCHAR(255) NOT NULL, storage_key VARCHAR(64) NOT NULL, mime_type VARCHAR(100) NOT NULL, size_bytes INT NOT NULL, request_id INT NOT NULL, UNIQUE INDEX UNIQ_25562796111795A5 (storage_key), UNIQUE INDEX UNIQ_25562796427EB8A5 (request_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE absence_request_decision (id INT AUTO_INCREMENT NOT NULL, step INT NOT NULL, decision VARCHAR(32) NOT NULL, comment LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, request_id INT NOT NULL, actor_id INT NOT NULL, INDEX IDX_C0B300BC427EB8A5 (request_id), INDEX IDX_C0B300BC10DAF24A (actor_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE absence_request_sequence (year INT NOT NULL, last_number INT NOT NULL, PRIMARY KEY (year)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE absence_request ADD CONSTRAINT FK_F211AA17ED442CF4 FOREIGN KEY (requester_id) REFERENCES app_user (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE absence_request ADD CONSTRAINT FK_F211AA17AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE absence_request_attachment ADD CONSTRAINT FK_25562796427EB8A5 FOREIGN KEY (request_id) REFERENCES absence_request (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE absence_request_decision ADD CONSTRAINT FK_C0B300BC427EB8A5 FOREIGN KEY (request_id) REFERENCES absence_request (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE absence_request_decision ADD CONSTRAINT FK_C0B300BC10DAF24A FOREIGN KEY (actor_id) REFERENCES app_user (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE absence_request DROP FOREIGN KEY FK_F211AA17ED442CF4');
        $this->addSql('ALTER TABLE absence_request DROP FOREIGN KEY FK_F211AA17AE80F5DF');
        $this->addSql('ALTER TABLE absence_request_attachment DROP FOREIGN KEY FK_25562796427EB8A5');
        $this->addSql('ALTER TABLE absence_request_decision DROP FOREIGN KEY FK_C0B300BC427EB8A5');
        $this->addSql('ALTER TABLE absence_request_decision DROP FOREIGN KEY FK_C0B300BC10DAF24A');
        $this->addSql('DROP TABLE absence_holiday');
        $this->addSql('DROP TABLE absence_request');
        $this->addSql('DROP TABLE absence_request_attachment');
        $this->addSql('DROP TABLE absence_request_decision');
        $this->addSql('DROP TABLE absence_request_sequence');
    }
}
