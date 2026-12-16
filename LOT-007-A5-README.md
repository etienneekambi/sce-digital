# LOT 007-A5 — Raccordement React / Symfony

Base : frontend.zip et correctif A1 validé ; contrats A3/A4 vérifiés. Aucun changement backend, Workspace, dépendance, migration ou configuration. Le CSS A1 est conservé avec une règle de neutralisation du fieldset et un curseur désactivé. Historique, traitement hiérarchique et notifications restent hors périmètre.

## Installation (PowerShell)
Arrêter Vite. Sauvegarder frontend/src/absence/AbsencePage.tsx et absence.css (et vérifier qu'aucune modification locale postérieure à A1 n'est écrasée). Extraire le ZIP à C:\xampp\htdocs\sce-digital. Redémarrer Vite. Vérifier que le proxy API pointe vers le serveur Symfony de recette et sa base dédiée. Conserver le calendrier de recette A3 ; ne jamais utiliser ses jours fériés fictifs en production.

```
cd C:\xampp\htdocs\sce-digital\frontend
npm run lint
npm run build
npm run dev
```
Tests autonomes (Node >=22, TypeScript local 6 ; compilation hors tsconfig) :
```
$testDir = Join-Path $env:TEMP ('sce-a5-' + [guid]::NewGuid())
New-Item -ItemType Directory $testDir | Out-Null
npx --no-install tsc --ignoreConfig --strict --target es2022 --module commonjs --lib es2022,dom --outDir $testDir src/absence/absenceApi.ts
if ($LASTEXITCODE -ne 0) { throw 'Compilation du test échouée' }
node tests/absence-api-check.cjs (Join-Path $testDir 'absenceApi.js')
```
Attendu : 21 checks passed. Pour TS 5.8, retirer --ignoreConfig. Tests avec fetch simulé, pas de serveur réel. Le développeur a exécuté ces 21 tests et la compilation stricte du service avec TS 5.8.3, ainsi qu'une transpilation syntaxique TSX. Les dépendances React/Vite exactes ne sont pas installées dans son environnement ; lint, build complet et rendu réel restent à valider localement.

## Recette (30 critères)
A — technique (5) : installation, lint, build, 21 tests, backend A4 inchangé (43 tests et schéma).
B — fonctionnel (10) : référentiels réels et identité ; département ; heures sans fichier ; jours sans fichier ; PDF ; JPEG ; PNG ; suppression de fichier avant envoi ; confirmation référence/durée serveur ; téléchargement depuis confirmation. Choisir des périodes libres et vérifier les lignes en base. Pour jours, calendrier annuel vérifié nécessaire ; utiliser uniquement le calendrier fictif de recette en test. La prévisualisation affiche les jours calendaires, le résultat affiche les jours ouvrables calculés par le serveur. Reprise par jours au plus tôt le lendemain de la fin.
C — sécurité/robustesse (10) : motif vide ; heures inversées ; reprise invalide ; fichier vide/interdit/>10 Mio ; plusieurs fichiers déposés ; chevauchement 409 et saisie conservée ; DG/DO et compte sans droit ; session expirée/CSRF ; double clic (une seule requête POST dans Network et une ligne SQL) ; résultat réseau incertain (aucune relance automatique, bouton bloqué dans le formulaire). Tester avec DevTools, uniquement sur données fictives. Un 503 après POST est traité comme incertain par prudence. Vérifier en base avant de quitter/recommencer. Le verrou est local au formulaire, pas une clé d'idempotence durable ; navigation, rechargement, onglets multiples peuvent contourner ce verrou. Le contrôle de chevauchement A3 reste la protection serveur. Les données ne sont pas persistées dans le navigateur ; elles sont perdues à la fermeture/rechargement ou expiration entraînant déconnexion. Pas de retry automatique du POST. CSRF renouvelé avant chaque tentative.
D — non-régression (5) : sidebar/header/logo/menu profil ; tableau de bord ; besoins et pièces ; responsive desktop/mobile ; authentification/déconnexion. Comparer à A1 sur les mêmes dimensions ; seul le texte d'état, la confirmation, le bouton actif et les erreurs doivent évoluer. Vérifier aucune navigation/recharge lors de la soumission.

SQL de vérification : SELECT id,reference,type,status,working_days,duration_minutes FROM absence_request ORDER BY id DESC LIMIT 10; SELECT request_id,original_name,mime_type,size_bytes FROM absence_request_attachment ORDER BY id DESC LIMIT 10;

Retour arrière : restaurer les deux fichiers sauvegardés, retirer absenceApi.ts et tests/absence-api-check.cjs, relancer lint/build. Ne supprimer aucune demande ni justificatif déjà soumis.
