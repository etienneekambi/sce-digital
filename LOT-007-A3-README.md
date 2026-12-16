# LOT 007-A3 — API de soumission

Prérequis : LOT 007-A2 + R1, migration Version20261216044459 appliquée. Extraire à la racine du projet. Aucun remplacement de code existant, aucune migration. Le fichier config/absence_holidays.json est nouveau : ne pas écraser un calendrier déjà renseigné lors d'une réinstallation.

## Contrat API
GET /api/absences/referentials : session valide, request.create, département actif. POST /api/absences : mêmes droits, X-CSRF-Token (GET /api/auth/csrf), Content-Type application/json. Les DG/DO sont exclus par PermissionPolicy existante. Aucun identifiant de demandeur, durée, statut, référence ni fichier accepté du client.

Heures : {"type":"hours","reason":"Recette","startDate":"2026-12-18","startTime":"08:00","endTime":"10:30","resumeDate":"2026-12-18","resumeTime":"10:30"}

Jours : {"type":"days","reason":"Recette","startDate":"2026-12-18","endDate":"2026-12-21","resumeDate":"2026-12-22","resumeTime":"08:00"}

Comment facultatif, texte 2000 caractères maximum. Dates locales Africa/Douala, heures HH:mm, période par jours inclusive convertie en intervalle semi-ouvert jusqu'au lendemain minuit. Stockage SQL UTC. Période par heures dans une seule journée. Plafond technique 366 jours calendaires par demande, dates 2000–2099. Aucune interdiction des dates passées n'a été introduite. 201 avec id/reference/status/validationStep/version/workingDays/durationMinutes. 400 JSON/champs invalides, 401 session, 403 droits/CSRF, 409 chevauchement, 415 type de contenu, 422 données métier, 503 calendrier ou service indisponible.

## Calendrier
Le manifeste livré est vide intentionnellement. Renseigner chaque année à partir de sources officielles vérifiées, puis synchroniser. Format (EXEMPLE FICTIF INCOMPLET, réservé à une base de test, ne pas utiliser en production) :
```json
{"years":{"2026":{"verified":true,"source":"FIXTURE DE RECETTE UNIQUEMENT","days":{"2026-12-19":"Jour férié fictif de test"}}}}
```
`php bin/console app:absence:holidays:sync --env=test` affiche le nombre de dates ; `php bin/console app:absence:holidays:sync --apply --env=test` remplace les dates des seules années présentes dans le manifeste, en transaction. Sauvegarder avant. Le service compare les dates de la table au manifeste ; année manquante ou désynchronisée => 503 pour les demandes par jours. Les demandes par heures ne dépendent pas du calendrier. Ne pas conserver la fixture pour un usage réel. Le manifeste n'est pas une preuve indépendante de l'exhaustivité officielle : validation humaine requise.

## Recette locale
```powershell
php bin/console cache:clear --env=test
php bin/console lint:container --env=test
php bin/console doctrine:schema:validate --env=test
php bin/console debug:router --env=test | Select-String absence
php tests/Absence/working_days_check.php
php tests/Absence/submission_input_check.php
composer audit
```
Attendu : 6 puis 20 checks passed. Dans le navigateur connecté avec un employé de recette, console DevTools (uniquement sur le site local) :
```js
const token = (await (await fetch('/api/auth/csrf')).json()).token;
const submit = async (body, csrf = token) => {
 const r = await fetch('/api/absences', {method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify(body)});
 return {status:r.status,body:await r.json()};
};
const h = {type:'hours',reason:'Recette A3',startDate:'2026-12-18',startTime:'08:00',endTime:'10:30',resumeDate:'2026-12-18',resumeTime:'10:30'};
await submit(h); // 201, 150 minutes, sur période libre
await submit(h); // 409
await submit({...h,startTime:'10:30',endTime:'11:00',resumeTime:'11:00'}); // 201, adjacent
await submit({...h,requesterId:999}); // 400
await submit({...h,endTime:'07:00'}); // 422
await submit(h,'invalid'); // 403
```
Tester les jours sur une autre période libre (ou autre employé) avec un calendrier de recette synchronisé. Tester DG/DO, utilisateur sans request.create, session expirée, anonyme. Pour la concurrence réelle, utiliser deux sessions indépendantes du même utilisateur, période libre identique : un 201, un 409 ; vérifier une seule ligne et une seule allocation. Deux utilisateurs différents sur période libre : références distinctes. Les tests navigateur créent de vraies données de recette ; ne pas exécuter en production. Ne pas effacer les données métier pour rejouer les tests : choisir d'autres périodes libres.

SQL de contrôle : SELECT reference, requester_id, starts_at, ends_at, working_days, duration_minutes, status, version FROM absence_request ORDER BY id DESC; SELECT year,last_number FROM absence_request_sequence; SELECT target,action FROM permission_audit_log WHERE action='ABSENCE_SUBMIT';

## Limites
Le protocole PermissionTransaction existant verrouille globalement catalogue, utilisateurs et droits ; choix de cohérence avec les écritures existantes, débit à mesurer. Les écritures futures doivent respecter ce protocole. Le circuit effectif, affectation du chef (y compris demande d'un chef lui-même), notifications, fichiers, lecture et connexion React restent hors périmètre. Le département actif est contrôlé, pas la disponibilité des validateurs. Les motifs/commentaires sont du texte brut à échapper à l'affichage. Pas de test Symfony/MariaDB exécuté dans l'environnement de génération. Tests autonomes et syntaxe uniquement.
