# Rôles et permissions

**Référence :** 006-C6-05 · **Date :** 15 décembre 2026 · **État :** backend des besoins validé en recette ; versionnement 006-C en attente.

## Matrice initiale (source DefaultRolePermissions.php)
Les droits réels peuvent différer après configuration. ROLE_USER est un rôle technique automatique, non un huitième profil métier.

| Permission | ADMIN | DG | DO | DEPARTMENT_HEAD | ASSISTANT | ACCOUNTANT | EMPLOYEE |
|---|---:|---:|---:|---:|---:|---:|---:|
| `accounting.assign` | — | — | — | — | — | Oui | — |
| `archive.configure` | Oui | — | — | — | — | — | — |
| `archive.view` | — | Oui | Oui | Oui | Oui | Oui | Oui |
| `dashboard.kpi` | — | Oui | Oui | — | — | — | — |
| `dashboard.timeline` | — | — | — | — | Oui | — | — |
| `dashboard.view` | Oui | Oui | Oui | Oui | Oui | Oui | Oui |
| `instruction.execute` | — | — | — | — | Oui | — | — |
| `instruction.view` | — | — | — | — | Oui | — | — |
| `permission.manage` | Oui | — | — | — | — | — | — |
| `profile.manage` | Oui | Oui | Oui | Oui | Oui | Oui | Oui |
| `referential.manage` | Oui | — | — | — | — | — | — |
| `request.approve.department` | — | — | — | Oui | — | — | — |
| `request.approve.direction` | — | Oui | Oui | — | — | — | — |
| `request.create` | — | — | — | Oui | Oui | Oui | Oui |
| `request.override` | — | Oui | — | — | — | — | — |
| `request.view.all` | — | Oui | Oui | — | Oui | — | — |
| `request.view.department` | — | Oui | Oui | Oui | — | — | — |
| `request.view.own` | — | — | — | Oui | Oui | Oui | Oui |
| `user.manage` | Oui | — | — | — | — | — | — |

Total : 19 permissions, 48 attributions. ADMIN technique n'a pas automatiquement accès aux demandes métier.

## Règles
- DG/DO ne créent pas de demandes, même avec exception ALLOW ; seul DG peut override.
- Instructions réservées à ASSISTANT, interdites si cumul avec DG/DO.
- permission.manage réservé au rôle ADMIN ; double autorisation pour les écritures de droits.
- Le dernier administrateur opérationnel est protégé.
- Les droits inconnus sont refusés. Les droits globaux de demandes, archives et comptabilité ne prouvent pas l'existence des modules correspondants.

## Administration
Utilisateurs : comptes, droits par rôle, droits individuels, journal. Restaurer un rôle rétablit ses droits par défaut ; restaurer un utilisateur efface ses exceptions, sans changer ses rôles. Un formulaire périmé doit être rechargé après 409. Les exceptions DENY priment sur l'héritage. Les périmètres propres/département/tous seront imposés par les services métier et voters de ressource.

## Application aux besoins (006-C)
Les périmètres sont désormais appliqués côté serveur. Un brouillon reste privé même si un autre compte dispose de request.view.all. Les écritures nécessitent request.create et la qualité d’auteur. Aucun nouveau droit ni changement de matrice : 19 permissions, 48 attributions.
