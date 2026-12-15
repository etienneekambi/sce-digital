# Registre des décisions

**Référence :** 006-C6-05 · **Date :** 15 décembre 2026 · **État :** backend des besoins validé en recette ; versionnement 006-C en attente.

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

## Décisions 006 validées par le PO
| ID | Décision |
|---|---|
| DEC-006-01 | Référence annuelle DB-AAAA-000001 à la soumission |
| DEC-006-02 | Brouillons modifiables et supprimables avant soumission |
| DEC-006-03 | FCFA XAF exclusivement, sans sélecteur de devise |
| DEC-006-04 | Quantités positives décimales et unité |
| DEC-006-05 | Prix facultatif, inconnu distinct de zéro, total incomplet signalé |
| DEC-006-06 | Bénéficiaire libre avec suggestions actives dès 2 caractères, raccourcis Moi-même et Responsable du projet si disponible |
| DEC-006-07 | Snapshots à la soumission |
| DEC-006-08 | Pièces jointes privées, téléchargement autorisé uniquement |
| DEC-006-09 | Pas de suppression après soumission, protection des références |
| DEC-006-10 | Transactions SQL et version optimiste |
| DEC-006-11 | Respect strict des maquettes approuvées sauf autorisation explicite |
| DEC-006-12 | Arrondi commercial par ligne au FCFA entier, somme des lignes arrondies, prix entier ou null, quantité jusqu’à 3 décimales |
| DEC-006-13 | Brouillon privé de l’auteur, y compris face aux directeurs et administrateurs |

Les décisions relatives aux pièces jointes et à l’interface restent à implémenter dans les lots correspondants.
