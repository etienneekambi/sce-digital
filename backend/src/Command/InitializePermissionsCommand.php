<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:permissions:init', description: 'Complète le catalogue sans rétablir les droits révoqués')]
final class InitializePermissionsCommand extends Command
{
    private const CATALOG = [
        ['dashboard.view', 'Accéder au tableau de bord', 'dashboard'],
        ['dashboard.kpi', 'Consulter les indicateurs', 'dashboard'],
        ['dashboard.timeline', 'Consulter le chronogramme', 'dashboard'],
        ['request.create', 'Créer une demande', 'request'],
        ['request.view.own', 'Consulter ses demandes', 'request'],
        ['request.view.department', 'Consulter les demandes du département', 'request'],
        ['request.view.all', 'Consulter toutes les demandes', 'request'],
        ['request.approve.department', 'Valider au niveau département', 'validation'],
        ['request.approve.direction', 'Valider au niveau direction', 'validation'],
        ['request.override', 'Réviser une décision du DO', 'validation'],
        ['instruction.view', 'Consulter les instructions', 'instruction'],
        ['instruction.execute', 'Exécuter les instructions', 'instruction'],
        ['accounting.assign', 'Affecter un code d’imputation', 'accounting'],
        ['archive.view', 'Consulter les archives autorisées', 'archive'],
        ['archive.configure', 'Configurer l’archivage', 'archive'],
        ['user.manage', 'Gérer les utilisateurs', 'administration'],
        ['permission.manage', 'Administrer les permissions', 'administration'],
        ['referential.manage', 'Gérer les référentiels métier', 'administration'],
        ['profile.manage', 'Gérer son profil', 'profile'],
    ];
    public function __construct(private Connection $connection) { parent::__construct(); }
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $this->connection->transactional(function (Connection $db): void {
            foreach (self::CATALOG as $row) {
                $db->executeStatement('INSERT INTO permission (code, label, category) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE code = code', $row);
            }
        });
        $io->success('Catalogue initialisé. Aucune affectation de droits modifiée.');
        return Command::SUCCESS;
    }
}
