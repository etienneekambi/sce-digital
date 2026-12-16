# LOT 007-A6 — Consultation des permissions
Patch incrémental sur A5 validé. Extraire à la racine sce-digital après sauvegarde des fichiers concernés. Aucun changement de schéma, de calendrier, de configuration ou de dépendance. Ne pas remplacer les autres fichiers du projet.

## Installation (PowerShell)
Depuis backend :
```
php bin/console doctrine:query:sql "SELECT DATABASE() AS base_active" --env=dev
php bin/console cache:clear --env=dev
php bin/console lint:container --env=dev
php bin/console doctrine:schema:validate --env=dev
php bin/console debug:router --env=dev | Select-String absence
php tests/Absence/read_check.php
php tests/Absence/submission_input_check.php
php tests/Absence/attachment_check.php
```
Base attendue sce_digital. Depuis frontend : `npm run lint`, `npm run build`, `node tests/absence-api-check.cjs`. Redémarrer les serveurs si nécessaire, conserver le port du proxy. Ne pas lancer de migration.

## API
GET /api/absences?q=&status=&type=&from=&to=&page=1&sort=recent (ou oldest). Dates locales inclusives, filtre par intersection de la période d'absence, 20 lignes par page, tri stable par soumission puis id. Recherche littérale référence/motif, paramètres SQL liés, filtres invalides 400. GET /api/absences/{id}, 404 pour absent ou hors périmètre. Session et version contrôlées, droits recalculés sous le protocole transactionnel existant. Union des droits own/department/all; département actuel du lecteur comparé au département enregistré de la demande. Aucun droit de lecture donne une liste vide. Justificatif via route A4 inchangée. Dates renvoyées en heure de Douala, fin inclusive pour les jours. Identité et département issus du snapshot historique. Décisions réellement enregistrées uniquement, pas de décision simulée. Aucun traitement hiérarchique ajouté.

## Recette
A1 base correcte et sauvegarde des fichiers; A2 lint PHP/container et routes; A3 schéma valide; A4 tests PHP; A5 lint/build frontend et test A5.
B1 liste des demandes existantes; B2 recherche référence; B3 recherche motif; B4 caractères % _ ! littéraux; B5 filtre statut; B6 filtre type; B7 filtre période incluant une absence intersectante; B8 tri récent/ancien; B9 pagination 20 (utiliser données de recette isolées si nécessaire); B10 aucun résultat; B11 réinitialisation; B12 actualisation après soumission; B13 fiche heures (UTC+1); B14 fiche jours (fin inclusive); B15 reprise, motif, commentaire, identité; B16 PDF/JPG/PNG téléchargement fidèle; B17 absence de justificatif; B18 circuit et historique sans décision fictive.
C1 collaborateur propre périmètre; C2 autre demande directe 404; C3 chef département périmètre; C4 autre département refusé; C5 DO/DG lecture selon droits et pas de création; C6 assistante selon habilitations; C7 anonyme 401 (ou refus par firewall); C8 révocation de droit et rechargement; C9 filtres invalides 400; C10 injection SQL sans effet; C11 aucun storage_key dans JSON; C12 cache no-store; C13 téléchargement interdit hors périmètre.
D1 formulaire A5 et soumission; D2 demandes de besoins; D3 login/logout et changement de compte sans fuite; D4 sidebar/header inchangés; D5 mobile/tablette, clavier; D6 erreur réseau et actualisation; D7 absence d'erreur JS.

## Limites et retour arrière
Tests exécutés dans le conteneur : 19 assertions PHP autonomes, lint des deux nouveaux fichiers PHP, transpilation syntaxique TSX. Pas de dépendances Symfony/React installées ici : pas de test d'intégration, de typecheck complet, de build ni de validation visuelle indépendante. Le protocole de verrouillage global existant est conservé pour cohérence des habilitations ; contention à mesurer avant production. Recherche motif par LIKE non indexable et pagination offset : charge à mesurer. Historique sans action de validation, notifications ou affectation de valideur. Pas de nouvelle migration. Restaurer AbsencePage.tsx A5 et supprimer les cinq nouveaux fichiers source/test (AbsenceRead.php, AbsenceReadController.php, AbsenceHistory.tsx, absenceHistory.css, read_check.php), puis vider cache et reconstruire. Les données restent intactes.
