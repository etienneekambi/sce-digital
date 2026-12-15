# Registre des décisions

**Référence :** E-05 · **Date :** 15 décembre 2026 · **État :** socle LOT 005, avant fusion Git.

| Décision | Choix retenu | Conséquence |
|---|---|---|
| Architecture | React + Symfony, MariaDB | API JSON, séparation UI/services |
| Session | Cookie HttpOnly, CSRF, même origine | Pas de JWT localStorage |
| Droits | Configurables, exceptions individuelles | Autorité serveur, audit |
| DEC01 | Double droit user.manage + permission.manage | Mutations sensibles protégées |
| DEC02 | Protocole transactionnel commun | Invariants et concurrence |
| DEC03 | Révision monotone | Détection de formulaires périmés |
| DEC04 | Plafond absolu 12 h configurable | Limite indépendante de l'activité |
| DEC05 | Validation JSON et rôles centralisée | Refus des structures invalides |
| DEC06 | Optimisation des lectures | À traiter sans affaiblir l'autorisation |
| Référentiels | Chef facultatif, un département par chef | Affectations contrôlées |
| UI | Actions icônes 48 px, confirmations contextualisées, toasts | Cohérence et accessibilité |
| DT-007 | Dérogation approuvée 15 décembre | Correction début LOT 006 |
| Planning V2 | Cible 27 décembre 2026 | Ambitieuse, dépend de la recette |

## Arbitrages métier encore nécessaires
Workflow sans chef de département, modalités finales email/SMS, export PDF et périmètre comptable : ne pas considérer les reports comme définitivement approuvés sans décision PO. PWA et signatures numériques ne sont pas implémentées. Les demandes traitées devront rester immuables ; DG seul peut déroger à une décision DO avec justification et audit.
