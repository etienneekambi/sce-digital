# Modèle de données

**Référence :** 006-C6-05 · **Date :** 15 décembre 2026 · **État :** backend des besoins validé en recette ; versionnement 006-C en attente.

## Tables du socle
| Table | Données / contraintes |
|---|---|
| app_user | email unique, password haché, roles JSON, identité, téléphones, département nullable, is_active, must_change_password, session_timeout, dates, deleted_at/by, security_version |
| department | code unique, nom, description, head_id nullable, is_active, dates |
| project | code unique, nom, description, manager_id nullable, is_active, dates |
| permission | catalogue code unique, libellé, catégorie et mécanisme de révision |
| role_permission | association rôle/permission unique |
| user_permission | association utilisateur/permission unique, effet ALLOW/DENY |
| permission_audit_log | acteur, cible, action, états avant/après JSON, date |
| doctrine_migration_versions | historique des migrations |

```mermaid
erDiagram
 DEPARTMENT o|--o{ APP_USER : rattache
 APP_USER o|--o| DEPARTMENT : dirige
 APP_USER o|--o{ PROJECT : gere
 APP_USER ||--o{ USER_PERMISSION : exceptions
 PERMISSION ||--o{ USER_PERMISSION : concerne
 PERMISSION ||--o{ ROLE_PERMISSION : heritee
```
Le chef doit appartenir au département qu'il dirige ; un chef ne dirige qu'un département selon la règle actuelle. Un responsable peut gérer plusieurs projets. La suppression physique d'un référentiel est conditionnée à l'absence de références. Les comptes sont supprimés logiquement. Les quatre tables des besoins sont livrées ; le workflow de validation reste à développer.

## Migrations inspectées
- `Version20261210163221.php`
- `Version20261212150000.php`
- `Version20261214130000.php`
- `Version20261215100000.php`
- `Version20261215120000.php`

Les migrations irréversibles nécessitent une sauvegarde et un plan de restauration. Ne jamais utiliser schema:update --force comme procédure de livraison.

## Besoins — migration Version20261215160000
| Table | Rôle |
|---|---|
| need_request | Agrégat, auteur, département, projet, bénéficiaire, statut, version, référence et snapshots |
| need_request_item | Désignation, quantité, unité, prix facultatif, montant, position |
| need_request_attachment | Métadonnées de pièces jointes générales ou de ligne |
| need_request_sequence | Compteur annuel transactionnel |

Référence DB-AAAA-000001 attribuée à la soumission, année Africa/Douala, dates UTC. Quantités positives à trois décimales maximum ; prix entier FCFA ou null. Arrondi commercial de chaque ligne au FCFA entier, somme des lignes arrondies ; stockage DECIMAL à deux décimales techniques. Prix inconnu distinct de zéro, total partiel signalé. Relations RESTRICT, snapshots à la soumission, version et transactions. Exemple : 2,375 × 3 500 = 8 313 FCFA. Six migrations appliquées, aucune en attente.
