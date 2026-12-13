# SCE DIGITAL — LOT 004-C5

## Autorisations backend et protection HTTP

Date de recette : 13 décembre 2026. Branche : `feature/dashboard`. Référence initiale : `7ed41d6`. Statut : recette validée, nettoyage et versionnement final à confirmer.

## Objectifs et architecture

Le backend Symfony reste l'autorité de sécurité. Le moteur de résolution C4 fournit les permissions effectives à partir des droits hérités et des exceptions individuelles. C5 introduit un voter Symfony, une couche d'accès aux permissions et une API de consultation des droits de l'utilisateur courant.

Le préfixe `PERMISSION_` identifie les attributs du voter, par exemple `PERMISSION_profile.manage`. Le voter traite les permissions globales ; les contrôles de portée métier sur les ressources seront introduits avec les modules concernés. Les attributs étrangers au voter ne relèvent pas de sa décision.

Les contraintes métier impératives restent prioritaires : interdiction de créer une demande pour les directeurs, dérogation réservée au DG, instructions réservées aux assistants hors direction, administration des droits réservée aux administrateurs. Un refus individuel prime sur une autorisation individuelle, puis viennent les droits hérités. L'absence de droit entraîne un refus.

## Contrat HTTP

| Route | Méthode | Protection |
|---|---|---|
| `/api/auth/permissions` | GET | Session valide, compte admissible ; permissions effectives propres à l'utilisateur courant |
| `/api/profile` | GET | Session valide et `profile.manage` |
| `/api/auth/me` | GET | Session authentifiée |
| `/api/profile/password` | POST | Session et CSRF, indépendamment de `profile.manage` |
| `/api/auth/logout` | POST | Session et CSRF |

L'API des permissions retourne un objet JSON de forme `{"permissions":["dashboard.view","profile.manage"]}` (exemple illustratif). Les droits sont triés ; les paramètres de sélection d'un autre utilisateur ne changent pas l'identité consultée. La réponse des permissions n'est pas mise en cache (`no-store`).

Codes attendus : 401 pour une session absente ou invalide, 403 pour un accès refusé ou un CSRF invalide, 503 pour une indisponibilité du stockage des permissions. L'erreur 503 est générique et ne divulgue pas de requête SQL ni de trace au client. La journalisation applicative signale l'indisponibilité. La session et les restrictions de changement obligatoire du mot de passe restent applicables.

## Périmètre de livraison

- Modifié : `backend/src/Controller/Api/AuthController.php`.
- Nouveaux : `backend/src/Security/Permission/PermissionAccess.php`, `PermissionExceptionSubscriber.php`, `PermissionUnavailable.php`, `PermissionVoter.php`.
- Nouveaux tests : `backend/tests/Security/PermissionHttpIntegrationTest.php`, `PermissionUnavailableHttpTest.php`, `PermissionVoterTest.php`.
- Documentation : `README-004-C5.md`.

Aucune nouvelle migration, dépendance ou modification frontend/configuration dans ce lot.

## Résultats de recette

| Suite | Tests | Assertions |
|---|---:|---:|
| PermissionResolver | 15 | 61 |
| PermissionVoter | 8 | 16 |
| PermissionHttpIntegration | 7 | 176 |
| PermissionUnavailableHttp | 1 | 37 |
| Consolidation C5 | 31 | 290 |

Exécution consolidée : 13,682 s, 36 Mo, code de sortie 0. Cumul distinct C4/C5 : 52 tests, 738 assertions, sans double comptage des réexécutions. Les tests C4 d'intégration et de comptage SQL ne font pas partie de cette consolidation C5.

Les tests HTTP couvrent notamment la révocation et la restauration des droits individuels et hérités, les changements de rôle, la désactivation, le changement obligatoire du mot de passe, les contraintes impératives, l'isolation de l'identité, l'anonymat et le CSRF. Le test d'indisponibilité simule une défaillance du stockage des permissions puis sa restauration.

Recette fonctionnelle E07 déclarée conforme par le PO : 12/12, aucune observation (connexion, identité, navigation, profil, notifications, actualisation, historique navigateur, tablette, mobile, console JavaScript, déconnexion et protection des routes).

Contrôles techniques : conteneurs Symfony dev/test conformes, 15 YAML valides, schémas Doctrine conformes, 2 migrations exécutées et 0 en attente, audits Composer/npm sans vulnérabilité signalée, ESLint et compilation React réussis.

Frontend : 2272 modules, compilation 6,63 s ; JS 312,82 Ko (gzip 98,92), CSS 20,39 Ko (gzip 5,39), HTML 0,62 Ko (gzip 0,37). Total gzip 104,68 Ko, identique à la référence de taille précédente. Ces chiffres ne mesurent pas la latence de navigation.

## Reproduction des tests

Depuis `backend`, utiliser une base de recette dédiée, jamais la base principale. Créer `sce_digital_recette_c5_test` et appliquer les migrations en environnement test avec une surcharge temporaire de DATABASE_URL pointant vers `sce_digital_recette_c5` (Doctrine ajoute le suffixe `_test`). Vérifier explicitement `SELECT DATABASE()` avant toute exécution. Ne pas afficher ni versionner la chaîne de connexion.

```powershell
php vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php --testdox tests/Security/PermissionResolverTest.php tests/Security/PermissionVoterTest.php tests/Security/PermissionHttpIntegrationTest.php tests/Security/PermissionUnavailableHttpTest.php
```

Ne pas lancer indistinctement tout `tests/Security` sur cette base : les suites d'intégration C4 utilisent leur propre base isolée. Restaurer la variable d'environnement après les tests et vérifier le schéma et les compteurs.

État de recette confirmé après consolidation : 18 permissions, 47 affectations, 0 exception, 0 audit, 0 utilisateur. État principal confirmé avant nettoyage : `sce_digital|18|47|0|0|1`, administrateur `1|1|0|30`, surcharge DATABASE_URL absente. Suppression de la base temporaire et contrôle post-nettoyage à confirmer lors de la clôture.

## Sécurité Git et anomalies

Périmètre des huit fichiers PHP conforme ; fichiers protégés inchangés ; `git diff --check` code 0 sur les fichiers suivis. Le contrôle du diff indexé reste à effectuer pour inclure les nouveaux fichiers. Exclusions Git et absence de `.env.local` dans l'index et l'historique local accessible confirmées par le PO. Ne pas versionner les secrets, caches ou dépendances installées.

AN-004-C5-001 : erreurs de rendu PSReadLine lors de collages multilignes (positions de curseur négatives). La recette consolidée a finalement réussi. Privilégier les commandes courtes ou les scripts non interactifs ; correction durable du terminal non vérifiée. Avertissements LF/CRLF Git sans erreur de diff constatée.

## Limites et suites

- Pas de test de charge en production ni de simulation de panne générale MariaDB.
- Le test de changement de rôle doit être renforcé pour vérifier explicitement le contenu de la toute première réponse si celle-ci est HTTP 200, et distinguer rafraîchissement immédiat et invalidation de session. La recette existante confirme les droits obtenus ensuite, pas nécessairement cette première réponse.
- Les contrôles de portée métier et la protection des futurs endpoints restent à implémenter.
- Les menus React restent filtrés par rôle jusqu'à C6 ; le frontend ne constitue jamais une frontière de sécurité.
- Vérifier les cookies Secure sous HTTPS et les en-têtes serveur lors du durcissement de production.
- C6 : consommation des permissions effectives et navigation dynamique ; C7 : administration des droits ; C8 : recette globale des autorisations.

Le commit et le push de C5 restent à confirmer. Ne pas fusionner dans `main` avant la recette finale du LOT 004.
