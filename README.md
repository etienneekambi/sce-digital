# SCE DIGITAL — Request Management System

**Référence :** 006-C6-05 · **Date :** 15 décembre 2026 · **État :** backend des besoins validé en recette ; versionnement 006-C en attente.

Application interne de SMART CONSULTING ENGINEERING. Product Owner : Etienne EKAMBI. Socle administratif fusionné dans main (385de93). Backend des demandes de besoins validé : brouillons, lecture, soumission et numérotation. Interface métier, pièces jointes et workflow restent à réaliser.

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

## État de livraison
243 tests, 3 776 assertions, retour 0 ; six migrations appliquées. Branche feature/needs-requests. Voir [rapport 006-C](docs/livraisons/LOT-006-C-RAPPORT-DE-CLOTURE.md).
