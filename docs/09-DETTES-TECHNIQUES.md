# Registre des dettes techniques

**Référence :** E-05 · **Date :** 15 décembre 2026 · **État :** socle LOT 005, avant fusion Git.

| ID | Sujet | Statut / échéance |
|---|---|---|
| DT-001 | Marges alerte mobile | Corrigé |
| DT-002 | Latence 401 intermittente | Surveillance, cause non établie |
| DT-003 | Recette smartphone | Fonctionnel validé ; nettoyage technique partiellement documenté |
| DT-004 | Rejeu cookie expiré | Contrôles réalisés ; traces HTTP partielles |
| DT-005 | Logo et favicon | Corrigé |
| DT-006 | Composer obsolète | Corrigé, 2.11.4 |
| DT-007 | Budget frontend dépassé | P2, dérogation PO, début LOT 006 |
| AN-005-C-001 | Isolation navigateur recette | Contourné ; cause non établie |
| AUD-F004 | Verrous exclusifs en lecture | Optimisation LOT 006 |
| AUD-F006 | Conservation session PHP | Avant production |
| AUD-F007 | Pagination administrative | Post-MVP |
| AUD-F008 | Durcissement production | P1 avant déploiement LOT 012 |

## DT-007 — Critères d'acceptation
Mesure E04 : JS 109,20 Ko gzip + CSS 7,01 = 116,21 Ko ; plafond 115,18, dépassement 1,03 Ko (0,89 %). Charger paresseusement administration/référentiels ; mesurer séparément initial et cumul des chunks ; initial inférieur à 115,18 Ko gzip, sans nouvelle dépendance ni régression. Lint, build et recette verte. Le PO a accepté la dérogation le 15 décembre.

## Anomalies clôturées
AN-005-E-001 : fixtures 18/47 remplacées par 19/48. AN-005-E-002 : ordre normalisé des rôles, test adapté sans modifier la décision attendue. AUD-F001/002/003/005 : correctif C2, recette finale verte. La clôture ne constitue pas une certification de sécurité générale.
