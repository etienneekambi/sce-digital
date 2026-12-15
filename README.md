# SCE DIGITAL — Request Management System

**Référence :** E-05 · **Date :** 15 décembre 2026 · **État :** socle LOT 005, avant fusion Git.

Application interne de SMART CONSULTING ENGINEERING. Product Owner : Etienne EKAMBI. Socle d'administration livré en recette ; demandes métier non encore implémentées.

## Démarrage rapide
Voir [Installation](docs/02-INSTALLATION.md). Backend Symfony 7.4 / PHP 8.3, frontend React TypeScript / Vite, MariaDB. Ne jamais utiliser la base principale pour PHPUnit.

## Référentiel documentaire
- [Architecture](docs/01-ARCHITECTURE.md)
- [Installation](docs/02-INSTALLATION.md)
- [Securite](docs/03-SECURITE.md)
- [Roles Et Permissions](docs/04-ROLES-ET-PERMISSIONS.md)
- [Api](docs/05-API.md)
- [Modele De Donnees](docs/06-MODELE-DE-DONNEES.md)
- [Tests Et Recette](docs/07-TESTS-ET-RECETTE.md)
- [Sauvegarde Et Restauration](docs/08-SAUVEGARDE-ET-RESTAURATION.md)
- [Dettes Techniques](docs/09-DETTES-TECHNIQUES.md)
- [Registre Des Decisions](docs/10-REGISTRE-DES-DECISIONS.md)
- [Rapport LOT 005](docs/livraisons/LOT-005-RAPPORT-DE-CLOTURE.md)
- [Historique](CHANGELOG.md)

## Maintenance
Mettre à jour les contrats API, les migrations, les décisions et les preuves de recette à chaque lot. Les secrets restent hors Git. Les résultats sont ceux communiqués par le PO ; aucune nouvelle exécution locale n'est revendiquée par ce document.
