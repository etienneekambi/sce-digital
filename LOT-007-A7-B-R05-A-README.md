# R05-A — Actions autorisées
Extraire à la racine du projet après R04-R1. Deux fichiers PHP remplacés, un test ajouté. Aucun changement de schéma, dépendance ou frontend. Conserver http_r04_router.php déjà installé.
GET /api/absences/{id}/actions : session requise, réponse {id,version,actions:[{action,commentRequired,attachmentAllowed}]}. Les actions sont indicatives à la version retournée; POST conserve ses contrôles, CSRF et verrouillage. Aucun changement des règles métier. Les refus de périmètre restent 404 lorsque le profil possède des droits mais pas la portée nécessaire. Les profils sans droits restent 403 comme dans le moteur existant.
Recette PowerShell depuis backend :
php bin/console cache:clear --env=test
php bin/console lint:container --env=test
php bin/console debug:router app_api_absence_actions --env=test
php tests/Absence/http_r05a.php --confirm-sce-digital-test > .\recette-r05a.log 2>&1
$code = $LASTEXITCODE
Get-Content .\recette-r05a.log
Write-Host "EXIT: $code"
php bin/console doctrine:schema:validate --env=test
php bin/console doctrine:schema:validate --env=dev
composer audit
Le test reprend les gardes, authentification réelle et nettoyage de R04-R1. Base TEST vide obligatoire. Ne pas committer les journaux. Syntaxe vérifiée en PHP 8.4; intégration Symfony/MariaDB non exécutée dans l'environnement de livraison. R05-B à F restent ouverts. Les verrous existants sont conservés; performance à mesurer en A8.
