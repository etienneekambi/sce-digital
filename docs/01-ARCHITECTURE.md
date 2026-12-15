# Architecture technique

**Référence :** E-05 · **Date :** 15 décembre 2026 · **État :** socle LOT 005, avant fusion Git.

## Composants
```mermaid
flowchart LR
 B[Navigateur React] -->|API JSON et cookie de session| S[Symfony]
 S --> A[Authentification et voter]
 A --> P[Résolution des permissions]
 S --> T[Services transactionnels]
 P --> D[(MariaDB)]
 T --> D
```
En développement, Vite écoute localhost:5173 et relaie /api vers 127.0.0.1:8000. En production privilégier une origine unique HTTPS ; configuration à valider au LOT 012.

| Couche | Responsabilité |
|---|---|
| backend/src/Controller/Api | Contrats HTTP, validation, identité |
| backend/src/Security/Permission | Résolution, politique, mutations, transactions |
| backend/src/Entity | Modèle Doctrine |
| backend/migrations | Évolution du schéma |
| backend/tests | Tests unitaires et intégration |
| frontend/src/admin | Comptes, permissions, référentiels |
| frontend/src/permissions | Cache mémoire et contrôle de navigation |
| frontend/src/workspace | Navigation et espace de travail |
| frontend/src/components | Confirmations et notifications |

## Conventions
Le serveur est l'autorité ; les contrôles React ne remplacent jamais un voter. TanStack Query conserve les droits en mémoire, actualise au focus et périodiquement (30 s), échoue en mode fermé. Les mutations sensibles utilisent un protocole transactionnel commun. Les écrans métier et indicateurs réels sont encore à développer ; aucun KPI fictif ne doit être présenté comme réel.

## Extension LOT 006
Introduire les agrégats de demandes et lignes, pièces jointes et autorisations par ressource. Préserver les références historiques, l'immuabilité des décisions et les contrôles de concurrence. Traiter DT-007 avant d'ajouter les écrans métier.
