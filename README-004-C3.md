# SCE DIGITAL - Lot 004-C3

## 1. Identification

- Projet : SCE DIGITAL - Request Management System
- Organisation : SMART CONSULTING ENGINEERING
- Lot : 004-C3
- Objet : Fondation persistante des permissions
- Date : 12 décembre 2026
- Branche : feature/dashboard
- Responsable projet : Etienne EKAMBI

## 2. Objectifs

Mettre en place le socle de données nécessaire à la gestion
dynamique et configurable des droits d'accès.

Ce lot prépare le moteur de résolution des permissions,
sans modifier les mécanismes d'autorisation existants.

## 3. Architecture technique

- Backend : Symfony 7.4.26
- PHP : 8.3.37
- Base de données : MariaDB 10.11.19
- Frontend : React, TypeScript et Vite 8.4.2

## 4. Composants livrés

### Entités Doctrine

- Permission
- RolePermission
- UserPermission
- PermissionAuditLog

### Repositories

- PermissionRepository
- RolePermissionRepository
- UserPermissionRepository
- PermissionAuditLogRepository

### Autres composants

- Enum PermissionEffect : ALLOW / DENY
- Commande InitializePermissionsCommand
- Migration Version20261212150000

## 5. Catalogue initial des permissions

| Permission | Description |
|---|---|
| dashboard.view | Consulter le tableau de bord |
| dashboard.kpi | Consulter les indicateurs |
| dashboard.timeline | Consulter le chronogramme |
| request.create | Créer une demande |
| request.view.own | Consulter ses propres demandes |
| request.view.department | Consulter les demandes du département |
| request.view.all | Consulter toutes les demandes |
| request.approve.department | Valider au niveau département |
| request.approve.direction | Valider au niveau direction |
| request.override | Réviser une décision de direction |
| instruction.view | Consulter les instructions |
| instruction.execute | Exécuter les instructions |
| accounting.assign | Affecter les imputations comptables |
| archive.view | Consulter les archives |
| archive.configure | Configurer l'archivage |
| user.manage | Administrer les utilisateurs |
| profile.manage | Gérer son profil |
| permission.manage | Administrer les permissions |

## 6. Affectations initiales

| Rôle | Nombre de permissions |
|---|---:|
| ROLE_ADMIN | 5 |
| ROLE_DG | 8 |
| ROLE_DO | 7 |
| ROLE_DEPARTMENT_HEAD | 7 |
| ROLE_ASSISTANT | 9 |
| ROLE_ACCOUNTANT | 6 |
| ROLE_EMPLOYEE | 5 |
| TOTAL | 47 |

## 7. État de la base de données après recette

- Entités Doctrine : 7
- Tables : 8
- Permissions : 18
- Affectations par rôle : 47
- Exceptions individuelles : 0
- Entrées du journal des permissions : 0
- Utilisateurs : 1
- Migrations exécutées : 2
- Migrations en attente : 0

## 8. Installation

Depuis le répertoire backend :

    php bin/console doctrine:migrations:migrate --no-interaction
    php bin/console doctrine:schema:validate

## 9. Initialisation du catalogue

    php bin/console app:permissions:init

La commande complète le catalogue des permissions.

Le scénario de recette IDEM-04 a démontré que deux
exécutions successives ne rétablissent pas un droit
volontairement révoqué.

Ce test a été réalisé dans une base isolée, ensuite
supprimée. La base principale a conservé ses 47
affectations initiales.

## 10. Résultats de la recette finale

| Domaine | Contrôles réussis |
|---|---:|
| Qualité technique du backend | 7/7 |
| Non-régression des API | 7/7 |
| Non-régression fonctionnelle React | 12/12 |
| Qualité technique du frontend | 3/3 |
| TOTAL | 29/29 |

- Erreurs syntaxiques PHP : 0
- Erreurs ESLint : 0
- Vulnérabilités signalées par Composer : 0
- Vulnérabilités signalées par npm : 0
- Compilation frontend : réussie
- Régressions constatées : 0

Ces contrôles ne constituent pas un audit de sécurité
exhaustif.

## 11. Performance du frontend

- Modules transformés : 2272
- JavaScript : 312,82 kB
- JavaScript gzip : 98,92 kB
- CSS : 20,39 kB
- CSS gzip : 5,39 kB
- Total JS + CSS gzip : 104,31 kB
- Variation du poids des ressources : 0 %

## 12. Anomalies et réserves

### AN-004-C3-001

Corruption présumée du cache Symfony.

Résolution opérationnelle :
suppression et reconstruction du cache.

Aucune récidive constatée pendant les contrôles suivants.
La cause profonde reste non formellement établie.

### Réserves pour la production

- HTTPS obligatoire.
- Vérification de l'attribut Secure des cookies.
- Limitation de l'exposition des versions techniques.
- Audit de sécurité complet avant mise en production.

## 13. Limites du lot

Ce lot fournit uniquement la persistance des permissions.

Les composants suivants restent à implémenter :

- Moteur dynamique de résolution des permissions.
- Application des exceptions individuelles ALLOW / DENY.
- Contraintes métier non contournables.
- Voters Symfony et contrôle des ressources.
- API d'administration des permissions.
- Interface React de gestion des droits.
- Navigation fondée sur les permissions effectives.
- Journalisation opérationnelle des modifications.

## 14. Prochain lot

004-C4 : moteur dynamique de résolution des permissions.

## 15. Statut

Recette technique et fonctionnelle validée.

Clôture définitive conditionnée au contrôle Git,
au commit et à la synchronisation avec le dépôt distant.
