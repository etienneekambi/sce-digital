# LOT 007-A4 — Installation et recette
Prérequis : A3 validé, PHP fileinfo, environnement de recette dédié. Sauvegarder base, fichiers et les deux fichiers A3 remplacés (AbsenceSubmission.php et AbsenceSubmissionController.php). Extraire à la racine sce-digital. Aucune migration, aucun changement frontend ni calendrier. Vérifier que le serveur HTTP et les commandes utilisent la même base et APP_ENV=test. Le stockage est backend/var/private/absence/test (prod pour production). Le document root Apache doit être backend/public, jamais backend ou racine du dépôt ; vérifier l'impossibilité d'accès HTTP direct. Ne pas exposer var via alias. Restreindre ACL Windows au compte serveur et administrateurs. Sauvegarder le stockage avec la base, ne pas purger var/private avec le cache. PHP upload_max_filesize >= 10M, post_max_size >= 12M, memory_limit >= 128M ; vérifier aussi les limites Apache/proxy. Redémarrer le serveur après changement php.ini.

## Contrôles PowerShell (backend)
```
php bin/console cache:clear --env=test
php bin/console lint:container --env=test
php bin/console doctrine:schema:validate --env=test
php bin/console debug:router --env=test | Select-String absence
php tests/Absence/working_days_check.php
php tests/Absence/submission_input_check.php
php tests/Absence/attachment_check.php
php bin/console app:absence:attachments:clean --env=test
composer audit
```
Attendus : 6,20,17 tests ; trois routes API ; commande de nettoyage en simulation.

## Contrat
POST /api/absences : JSON A3 inchangé ; multipart/form-data avec champ texte payload (JSON A3) et fichier attachment facultatif. X-CSRF-Token api. Ne pas définir Content-Type manuellement dans fetch. Aucun endpoint de remplacement/suppression. GET /api/absences/{id}/attachment : téléchargement forcé octet-stream, no-store, nosniff ; droits request.view.all, request.view.own pour propriétaire, request.view.department pour département courant correspondant à la demande. 404 pour absent ou interdit, 401 session invalide, 503 fichier manquant/corrompu. Audit ABSENCE_SUBMIT avec métadonnées et ABSENCE_ATTACHMENT_DOWNLOAD (autorisation/lecture réussie, pas preuve de réception client).

## Recette navigateur
Session collaborateur de recette. Choisir période libre. Dans console :
```js
var tokenA4=(await (await fetch('/api/auth/csrf')).json()).token;
var payloadA4={type:'hours',reason:'Recette A4 '+Date.now(),startDate:'2026-12-31',startTime:'08:00',endTime:'09:00',resumeDate:'2026-12-31',resumeTime:'09:00'};
var sendA4=async(file, payload=payloadA4, token=tokenA4)=>{var f=new FormData();f.append('payload',JSON.stringify(payload));if(file)f.append('attachment',file);var r=await fetch('/api/absences',{method:'POST',headers:{'X-CSRF-Token':token},body:f});return {status:r.status,body:await r.json()};};
var picker=document.createElement('input');picker.type='file';picker.onchange=async()=>{window.a4file=picker.files[0];console.log(await sendA4(window.a4file));};picker.click();
```
Choisir un vrai PDF de recette. 201 et attachment.name/mimeType/sizeBytes. Noter id. Télécharger via URL /api/absences/ID/attachment et comparer SHA256 avec Get-FileHash du fichier original. Répéter sur périodes libres avec JPEG, PNG et sans fichier. Tester fichier texte renommé .pdf, fichier vide, >10 Mio, fichier tronqué, tableau attachment[] (400), CSRF invalide (403), DG/DO (403 avec fichier valide), chevauchement (409). Chaque rejet doit laisser le nombre de demandes et pièces inchangé. Après changement de session récupérer un nouveau jeton. Tester GET propriétaire 200, autre employé 404, chef du même département 200 si droit, chef autre département 404, DG/DO 200 si droit, anonyme 401. Vérifier accès HTTP direct au stockage impossible. Tester corruption sur une pièce de recette uniquement : sauvegarder blob, modifier un octet, GET 503, restaurer blob, GET 200.

SQL : SELECT id,request_id,original_name,mime_type,size_bytes FROM absence_request_attachment; SELECT target,action FROM permission_audit_log WHERE action IN ('ABSENCE_SUBMIT','ABSENCE_ATTACHMENT_DOWNLOAD');

## Stockage et limites
Le blob contient un préfixe aléatoire de 32 octets suivi du fichier. storage_key est SHA-256 du blob complet, vérifié à chaque lecture ; ce n'est pas le hash du fichier original. Pas de migration. Les écritures SQL demande/pièce/audit sont atomiques ; le disque n'est pas transactionnel. Un échec après écriture disque peut laisser un orphelin, conservé par prudence en cas de commit incertain. Nettoyage manuel sous verrou commun, simulation par défaut, --apply uniquement après sauvegarde et vérification de la base/environnement, délai 24h. Ne jamais partager un répertoire entre bases indépendantes. Contrôles PDF signature/EOF et images en-tête/dimensions/fin, pas de parseur complet ni antivirus ; contenu malveillant encore possible, téléchargement forcé. PHP peut écraser des champs multipart répétés de même nom avant Symfony ; un seul fichier est persisté, tableaux rejetés. Limites HTTP/PHP peuvent produire 400/413 avant contrôleur. Aucun test de charge ni intégration Symfony/MariaDB exécuté par le développeur dans le conteneur. Le verrou global A3 reste utilisé. Prévoir scan antivirus et politique de conservation avant production.

## Retour arrière
Avant usage réel, restaurer les deux fichiers A3 sauvegardés et retirer les nouveaux fichiers. Ne pas supprimer les blobs ni les lignes de pièces ; sauvegarder ensemble base et stockage. Si des demandes A4 existent, planifier le retour avec le PO pour ne pas perdre leur accès.
