# Modèle de données

**Référence :** E-05 · **Date :** 15 décembre 2026 · **État :** socle LOT 005, avant fusion Git.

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
Le chef doit appartenir au département qu'il dirige ; un chef ne dirige qu'un département selon la règle actuelle. Un responsable peut gérer plusieurs projets. La suppression physique d'un référentiel est conditionnée à l'absence de références. Les comptes sont supprimés logiquement. Les tables de demandes et de workflow ne sont pas encore livrées.

## Migrations inspectées
- `Version20261210163221.php`
- `Version20261212150000.php`
- `Version20261214130000.php`
- `Version20261215100000.php`
- `Version20261215120000.php`

Les migrations irréversibles nécessitent une sauvegarde et un plan de restauration. Ne jamais utiliser schema:update --force comme procédure de livraison.
