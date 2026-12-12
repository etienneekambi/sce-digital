<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212150000 extends AbstractMigration
{
    public function getDescription(): string { return 'Permission catalog, default grants and audit storage'; }
    public function isTransactional(): bool { return false; }
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE permission (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(80) NOT NULL, label VARCHAR(180) NOT NULL, category VARCHAR(40) NOT NULL, UNIQUE INDEX uniq_permission_code (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB');
        $this->addSql('CREATE TABLE role_permission (id INT AUTO_INCREMENT NOT NULL, role VARCHAR(40) NOT NULL, permission_id INT NOT NULL, INDEX idx_rp_permission (permission_id), UNIQUE INDEX uniq_role_permission (role, permission_id), PRIMARY KEY (id), CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id) REFERENCES permission (id) ON DELETE CASCADE) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB');
        $this->addSql('CREATE TABLE user_permission (id INT AUTO_INCREMENT NOT NULL, user_id INT NOT NULL, permission_id INT NOT NULL, effect VARCHAR(5) NOT NULL, INDEX idx_up_user (user_id), INDEX idx_up_permission (permission_id), UNIQUE INDEX uniq_user_permission (user_id, permission_id), PRIMARY KEY (id), CONSTRAINT fk_up_user FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE, CONSTRAINT fk_up_permission FOREIGN KEY (permission_id) REFERENCES permission (id) ON DELETE CASCADE) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB');
        $this->addSql('CREATE TABLE permission_audit_log (id INT AUTO_INCREMENT NOT NULL, actor_id INT NOT NULL, target VARCHAR(80) NOT NULL, action VARCHAR(80) NOT NULL, before_state JSON NOT NULL, after_state JSON NOT NULL, created_at DATETIME NOT NULL, INDEX idx_pal_created (created_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB');
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['dashboard.view', 'Accéder au tableau de bord', 'dashboard']);
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['dashboard.kpi', 'Consulter les indicateurs', 'dashboard']);
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['dashboard.timeline', 'Consulter le chronogramme', 'dashboard']);
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['request.create', 'Créer une demande', 'request']);
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['request.view.own', 'Consulter ses demandes', 'request']);
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['request.view.department', 'Consulter les demandes du département', 'request']);
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['request.view.all', 'Consulter toutes les demandes', 'request']);
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['request.approve.department', 'Valider au niveau département', 'validation']);
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['request.approve.direction', 'Valider au niveau direction', 'validation']);
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['request.override', 'Réviser une décision du DO', 'validation']);
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['instruction.view', 'Consulter les instructions', 'instruction']);
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['instruction.execute', 'Exécuter les instructions', 'instruction']);
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['accounting.assign', 'Affecter un code d’imputation', 'accounting']);
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['archive.view', 'Consulter les archives autorisées', 'archive']);
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['archive.configure', 'Configurer l’archivage', 'archive']);
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['user.manage', 'Gérer les utilisateurs', 'administration']);
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['permission.manage', 'Administrer les permissions', 'administration']);
        $this->addSql('INSERT INTO permission (code, label, category) VALUES (?, ?, ?)', ['profile.manage', 'Gérer son profil', 'profile']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ADMIN', 'dashboard.view']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ADMIN', 'archive.configure']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ADMIN', 'user.manage']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ADMIN', 'permission.manage']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ADMIN', 'profile.manage']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DG', 'dashboard.view']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DG', 'dashboard.kpi']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DG', 'request.view.department']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DG', 'request.view.all']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DG', 'request.approve.direction']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DG', 'request.override']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DG', 'archive.view']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DG', 'profile.manage']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DO', 'dashboard.view']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DO', 'dashboard.kpi']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DO', 'request.view.department']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DO', 'request.view.all']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DO', 'request.approve.direction']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DO', 'archive.view']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DO', 'profile.manage']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DEPARTMENT_HEAD', 'dashboard.view']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DEPARTMENT_HEAD', 'request.create']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DEPARTMENT_HEAD', 'request.view.own']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DEPARTMENT_HEAD', 'request.view.department']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DEPARTMENT_HEAD', 'request.approve.department']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DEPARTMENT_HEAD', 'archive.view']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_DEPARTMENT_HEAD', 'profile.manage']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ASSISTANT', 'dashboard.view']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ASSISTANT', 'dashboard.timeline']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ASSISTANT', 'request.create']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ASSISTANT', 'request.view.own']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ASSISTANT', 'request.view.all']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ASSISTANT', 'instruction.view']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ASSISTANT', 'instruction.execute']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ASSISTANT', 'archive.view']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ASSISTANT', 'profile.manage']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ACCOUNTANT', 'dashboard.view']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ACCOUNTANT', 'request.create']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ACCOUNTANT', 'request.view.own']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ACCOUNTANT', 'accounting.assign']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ACCOUNTANT', 'archive.view']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_ACCOUNTANT', 'profile.manage']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_EMPLOYEE', 'dashboard.view']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_EMPLOYEE', 'request.create']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_EMPLOYEE', 'request.view.own']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_EMPLOYEE', 'archive.view']);
        $this->addSql('INSERT INTO role_permission (role, permission_id) SELECT ?, id FROM permission WHERE code = ?', ['ROLE_EMPLOYEE', 'profile.manage']);
    }
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Permission and audit data must not be destroyed by rollback.');
    }
}
