# Historique des livraisons

**Référence :** 006-C6-05 · **Date :** 15 décembre 2026 · **État :** backend des besoins validé en recette ; versionnement 006-C en attente.

## LOT 005 — 15 décembre 2026 (fusion confirmée : 385de93)
- A : mutations de comptes, suppression logique, révocation de session.
- B : API administrative, validation JSON, révision persistante, restauration des droits, plafond de session.
- C : interface comptes, droits par rôle et individuels, journal d'audit.
- D : départements, projets, affectations, protections des responsables, confirmations et notifications visuelles.
- E : recette isolée, restauration SQL, audit et correctifs C1/C2/R1 ; 218 tests et 3 240 assertions.

## LOT 004
Espace de travail, navigation responsive, inactivité réelle, permissions dynamiques et voter Symfony. Commits de référence : 13e8193, 932761f, f7977ab, 7ed41d6, 0a2f2c8, 4c899db.

## LOTS 001–003
Fondation technique, entités User/Department/Project, authentification et interface de connexion. Références : 638c58b, 8ddda8b, 38d4de4, fcaf44f.

## Prochain lot
006-D : interface des besoins, puis 006-E : pièces jointes. Aucun tag de livraison final déclaré.

## LOT 006 — 15 décembre 2026
- A : chargement différé administration/référentiels, DT-007 clôturée (2514bcc).
- B : modèle et migration des besoins (ceaa370).
- AM-006-001 : suppression du titre redondant de connexion (788ccb5).
- C : huit routes REST, périmètres, calculs FCFA, brouillons, soumission transactionnelle, snapshots et audit événementiel. Recette 243 tests / 3 776 assertions ; commit en attente.
