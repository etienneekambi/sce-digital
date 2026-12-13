# LOT 004-C6 — Autorisations dynamiques du frontend

**Projet :** SCE DIGITAL – Request Management System
**Date de recette :** 13 décembre 2026
**Branche :** `feature/dashboard`
**Commit de référence C5 :** `0a2f2c8`
**Statut :** développement et recette terminés ; versionnement à effectuer.

## 1. Objectif et périmètre

Adapter l'interface React aux permissions effectives calculées par Symfony, sans dépendance applicative supplémentaire, migration ou modification du backend. Le serveur demeure l'autorité de sécurité ; masquer un menu ne constitue pas une autorisation métier.

## 2. Architecture

- Lecture de `GET /api/auth/permissions` par TanStack Query, avec clé par utilisateur et cache mémoire uniquement.
- Actualisation toutes les 30 secondes dans l'onglet actif, au retour du focus et à la reconnexion réseau.
- Validation de la structure JSON et filtrage des codes inconnus.
- `PermissionsProvider`, `usePermissions`, `RequirePermission` et `Can` centralisent les décisions d'affichage.
- Les routes directes et les menus sont soumis aux permissions ; les rôles affichés servent à identifier le profil.
- En cas d'erreur de lecture, les permissions précédentes ne sont plus utilisables (fail closed). HTTP 401 entraîne l'expiration côté frontend ; HTTP 403 déclenche une relecture de l'identité ; HTTP 503 et erreurs réseau permettent une nouvelle tentative.
- Purge du cache de permissions lors de la déconnexion ou de l'expiration ; aucune persistance des droits dans localStorage ou sessionStorage.
- Les interrogations automatiques ne prolongent pas la session d'inactivité.

## 3. Correspondance navigation / permissions

| Écran | Permission requise (au moins une si plusieurs) |
|---|---|
| Tableau de bord | dashboard.view |
| Demandes de besoins et permissions | request.create, request.view.own, request.view.department, request.view.all |
| Instructions | instruction.view |
| Archives | archive.view |
| Utilisateurs | user.manage, permission.manage |
| Profil | profile.manage |
| Emplacements KPI | dashboard.kpi |
| Chronogramme | dashboard.timeline |

Les KPI et chronogrammes restent des emplacements, sans données métier fictives. Les contraintes absolues et la priorité DENY sur ALLOW restent appliquées par le moteur backend C4/C5.

## 4. Fichiers livrés

Modifiés :
- `frontend/src/App.tsx`
- `frontend/src/api/auth.ts`
- `frontend/src/workspace/Workspace.tsx`
- `frontend/src/workspace/navigation.ts`

Créés dans `frontend/src/permissions/` :
- `Can.tsx`
- `PermissionsContext.ts`
- `PermissionsProvider.tsx`
- `RequirePermission.tsx`
- `types.ts`
- `usePermissions.ts`

## 5. Recette fonctionnelle

Résultats communiqués par l'opérateur local :

| Série | Contrôles réussis |
|---|---:|
| Administrateur | 14/14 |
| Changement obligatoire de mot de passe | 12/12 |
| Cinq autres profils | 30/30 |
| Exceptions et contraintes absolues | 49/49 |
| Routes directes et actualisation dynamique | 8/8 |
| Résilience et isolation, série manuelle | 16/16 |
| Résilience, série Playwright | 7/7 |
| Non-régression visuelle finale | 10/10 |
| **Total** | **146/146** |

Les contrôles manuels sont déclaratifs. La recette Playwright a été exécutée avec la version 1.66.0, Chromium 160.0.8195.19, un worker, en 5,1 minutes : HTTP 503, JSON illisible, structure incorrecte, HTTP 401, HTTP 403 et relecture identité, reprise automatique, reprise manuelle. Les erreurs HTTP sont simulées côté navigateur ; elles ne constituent pas une panne réelle du backend. La recette C5 couvrait séparément une indisponibilité du moteur backend.

Les contrôles visuels couvrent desktop, tablette 768 px, mobile 390 et 320 px, navigation, profil, déconnexion, F5, identité visuelle et console. Les délais de propagation de 4 secondes observés dans certains essais ne constituent pas une garantie ; la cadence nominale est de 30 secondes en onglet actif.

## 6. Contrôles techniques et performance

- ESLint et compilation TypeScript/Vite réussis ; 2 278 modules, build observé 2,10 s.
- Conteneur Symfony et mapping Doctrine valides ; schéma synchronisé ; deux migrations exécutées, aucune en attente.
- Audits npm et Composer : aucune vulnérabilité signalée à la date de recette.
- Aucun changement backend, package.json ou package-lock.json signalé par Git.

| Mesure gzip | C5 | C6 |
|---|---:|---:|
| JS | 98,92 Ko | 99,79 Ko |
| CSS | 5,39 Ko | 5,39 Ko |
| Total | 104,31 Ko | 105,18 Ko |

Surcoût : 0,87 Ko (+0,83 %), inférieur au budget de 5 Ko ; marge 4,13 Ko. Le poids compressé n'est pas une mesure de latence utilisateur.

## 7. Nettoyage et intégrité

Sauvegarde locale hors dépôt créée le 13/12/2026 avant nettoyage : 15 412 octets, code de sortie 0, marqueur de fin présent. Restaurabilité non testée.

Quatre comptes techniques supprimés via le script de recette ; base `sce_digital_recette_c6` supprimée. État final communiqué : `sce_digital | 7 utilisateurs | 1 département | 18 permissions | 47 droits hérités | 0 exception | 0 audit`. Sept comptes actifs, aucun changement de mot de passe obligatoire, délai de session 30 minutes. API et base opérationnelles, frontend HTTP 200. La liste exacte des identifiants après nettoyage reste à confirmer indépendamment avant commit.

L'environnement Playwright et les scripts de recette sont conservés hors dépôt. Aucun mot de passe ni dump SQL ne doit être versionné.

## 8. Anomalies et réserves

| Référence | État |
|---|---|
| AN-004-C6-001 — Port 8000 occupé | Résolue |
| AN-004-C6-002 — Authentification en base isolée | Contournée ; cause inconnue |
| AN-004-C6-003 — Département | Fausse alerte, contrôle ciblé conforme |
| AN-004-C6-004 — Analyse HTML PowerShell | Résolue avec UseBasicParsing |
| AN-004-C6-005 — Sorties terminal incomplètes | Inventaire avant nettoyage confirmé par requêtes ciblées ; cause d'affichage non démontrée |

Rotation des mots de passe techniques confirmée avant leur suppression. L'état Git initial avant extraction C6 n'a pas été directement attesté. La restauration des sauvegardes reste à tester. Les avertissements LF/CRLF ne sont pas bloquants ; contrôler également les nouveaux fichiers après indexation.

## 9. Suites

C7 : interface d'administration des droits, mutations sécurisées, audit, protection contre l'escalade de privilèges. C8 : recette globale des autorisations, renforcement du test C5 de changement de rôle. Les autorisations par ressource métier restent à implémenter avec les workflows. Corriger également le statut documentaire de clôture du README C5, dont le commit et le push ont été effectués.

## 10. Versionnement

Commit C6 et push à réaliser après contrôle final des identifiants, revue des fichiers indexés et vérification des secrets. Ne pas fusionner dans main avant la clôture du LOT 004 selon le plan retenu.
