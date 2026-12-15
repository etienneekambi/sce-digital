# Registre des dettes techniques

**Référence :** 006-C6-05 · **Date :** 15 décembre 2026 · **État :** backend des besoins validé en recette ; versionnement 006-C en attente.

| ID | Sujet | Statut / échéance |
|---|---|---|
| DT-001 | Marges alerte mobile | Corrigé |
| DT-002 | Latence 401 intermittente | Surveillance, cause non établie |
| DT-003 | Recette smartphone | Fonctionnel validé ; nettoyage technique partiellement documenté |
| DT-004 | Rejeu cookie expiré | Contrôles réalisés ; traces HTTP partielles |
| DT-005 | Logo et favicon | Corrigé |
| DT-006 | Composer obsolète | Corrigé, 2.11.4 |
| DT-007 | Budget frontend dépassé | Clôturée 15 décembre, commit 2514bcc |
| AN-005-C-001 | Isolation navigateur recette | Contourné ; cause non établie |
| AUD-F004 | Verrous exclusifs en lecture | Ouverte ; avant production, échéance à confirmer avec PO |
| AUD-F006 | Conservation session PHP | Avant production |
| AUD-F007 | Pagination administrative | Post-MVP |
| AUD-F008 | Durcissement production | P1 avant déploiement LOT 012 |

## DT-007 — Critères d'acceptation
Mesure E04 : JS 109,20 Ko gzip + CSS 7,01 = 116,21 Ko ; plafond 115,18, dépassement 1,03 Ko (0,89 %). Charger paresseusement administration/référentiels ; mesurer séparément initial et cumul des chunks ; initial inférieur à 115,18 Ko gzip, sans nouvelle dépendance ni régression. Lint, build et recette verte. Le PO a accepté la dérogation le 15 décembre.

## Anomalies clôturées
AN-005-E-001 : fixtures 18/47 remplacées par 19/48. AN-005-E-002 : ordre normalisé des rôles, test adapté sans modifier la décision attendue. AUD-F001/002/003/005 : correctif C2, recette finale verte. La clôture ne constitue pas une certification de sécurité générale.

## Actualisation 006-C
DT-007 : initial 108,54 Ko gzip après lazy loading, contre 116,21 auparavant ; plafond 115,18 respecté. Après AM-006-001 : 108,53 Ko. Chunks différés 11,87 Ko ; cumul 120,41 Ko lors de 006-A. Objectif facultatif 105 non atteint. Lint/build/audit et 14 contrôles PERF validés selon PO.

Anomalies clôturées : AN-006-A-001 cache compilé obsolète ; AN-006-A-002 port occupé ; AN-006-B-001 type Doctrine de version ; AN-006-C5-A-001 fichier absent ; AN-006-C5-A-002 namespace KernelBrowser (R1).

Réserves : verrous SQL exclusifs en lecture ; charge élargie LOT 011 ; pièces jointes LOT 006-E ; procédure de redémarrage sécurisé à planifier ; vérification HTTP après cache dev ; audit exhaustif des secrets non réalisé. Réserve restauration role_permission et conservation PHP des sessions maintenues.
