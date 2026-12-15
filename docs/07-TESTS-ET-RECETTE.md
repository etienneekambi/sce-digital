# Tests et recette

**Référence :** 006-C6-05 · **Date :** 15 décembre 2026 · **État :** backend des besoins validé en recette ; versionnement 006-C en attente.

## Isolation obligatoire
Depuis backend, PowerShell :
```powershell
$dbLine = Get-Content .env.local | Where-Object { $_ -match '^\s*DATABASE_URL=' } | Select-Object -First 1
if (-not $dbLine) { throw "DATABASE_URL introuvable" }
$dbUrl = ($dbLine -replace '^\s*DATABASE_URL=', '').Trim().Trim('"').Trim("'")
if ($dbUrl -notmatch '/sce_digital(?=\?|$)') { throw "Base source inattendue" }
$env:DATABASE_URL = $dbUrl -replace '/sce_digital(?=\?|$)', '/sce_digital_recette_c7'
$env:APP_ENV = 'test'
php bin/console cache:clear --env=test
php bin/console doctrine:query:sql "SELECT DATABASE() AS database_name" --env=test
```
La base réelle doit être exactement `sce_digital_recette_c7_test` (suffixe Doctrine). Sinon arrêter. Créer et migrer cette base isolée si nécessaire, jamais la base principale. Exécuter :
```powershell
php vendor/bin/phpunit --bootstrap vendor/autoload.php tests --colors=never
Write-Host "Code retour PHPUnit : $LASTEXITCODE"
```
Vérifier les compteurs après recette, puis supprimer les variables d'environnement temporaires et confirmer la base dev.

## Résultats communiqués par le PO
| Étape | Tests | Assertions |
|---|---:|---:|
| E-C1 | 211 | 3184 |
| E-C2 avant R1 | 218 (1 échec) | 3238 |
| E-C2-R1 | 218 réussis | 3240 |

Code retour final 0. Test ciblé PermissionResolver : 15/61. Garde administrateur 14/14, resolver verrouillé 21/37, HTTP individuel 12/321. Recette fonctionnelle sécurité 12/12 déclarée. Couverture de code en pourcentage non mesurée.

Base recette finale : 0 utilisateurs, 19 permissions, 48 attributions, 0 exceptions, 0 audits, 0 départements, 0 projets, 5 migrations. Base principale : 7 comptes non supprimés, 19 permissions, 48 attributions, 5 migrations. Ces compteurs ne constituent pas une comparaison exhaustive des données.

## Non-régression à chaque lot
Authentification, expiration, refus d'accès, dernier admin, concurrence, restauration des droits, affectations, audit, navigation mobile, lint, build et audits de dépendances. Ne pas affaiblir les assertions pour obtenir un résultat vert.

## Recette LOT 006 (15 décembre)
| Campagne | Tests | Assertions |
|---|---:|---:|
| 006-B | 223 | 3264 |
| C1 | 227 | 3274 |
| C2-C3 | 231 | 3297 |
| C5-A ciblée | 8 | 322 |
| C5-A consolidée | 239 | 3619 |
| C5-B ciblée | 4 | 157 |
| C5-B consolidée | 243 | 3776 |

Dernière campagne : retour 0. C5-B utilise des processus PHP indépendants (proc_open) et des connexions MariaDB distinctes ; ne pas lancer de recettes simultanées. Contrôles INT-01 à 08 : double soumission, références uniques, version obsolète, rollback, projet inactif, snapshots, total partiel, séquence annuelle. La barrière de départ ne garantit pas un chevauchement précis des verrous. Pas de mesure de couverture ni de charge à grande échelle.

Contrôle final recette : app_user, department, project, need_request, need_request_item, need_request_attachment, need_request_sequence, user_permission, permission_audit_log = 0 ; permission = 19, role_permission = 48, doctrine_migration_versions = 6. Retour dev confirmé : sce_digital, 7 comptes non supprimés, 0 demande, 19 permissions, 48 attributions, 6 migrations, conteneur et schéma valides, composer audit sans avis. Résultats communiqués par le PO, non réexécutés pour cette documentation.
