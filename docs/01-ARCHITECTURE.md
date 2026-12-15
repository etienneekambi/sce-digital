# Architecture technique

**Référence :** 006-C6-05 · **Date :** 15 décembre 2026 · **État :** backend des besoins validé en recette ; versionnement 006-C en attente.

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
Le domaine besoins est introduit : NeedScope, NeedReadService, NeedWriteService, NeedAmounts et NeedReferenceAllocator. Les contrôleurs NeedReadController et NeedWriteController exposent huit routes. Les mutations utilisent le protocole transactionnel commun ; les verrous globaux restent à optimiser. Les pièces jointes ont un modèle de métadonnées, mais leur stockage et leur API restent à réaliser. DT-007 clôturée par chargement différé des modules administratifs.
