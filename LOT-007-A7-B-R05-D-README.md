# R05-D — Dossier d’incident AN-007-A7-003 / LT-004
Date : 17 décembre 2026. Projet SCE DIGITAL.

## Faits et preuves
R04 initial : garde de base et serveur réussie, puis assertion « CSRF owner HTTP 200 » en échec, sortie 255. L’assertion exigeait à la fois le statut attendu et un JSON décodé en tableau. Le statut 200 seul ne prouve donc pas la validité du corps. Le diagnostic manuel a obtenu un JSON avec token et cookie de session. Le corps exact de la réponse fautive n’a pas été conservé. R04-R1 : 66/66 contrôles HTTP, sortie 0, nettoyage confirmé par le PO. R05-A/B et R05-C ont ensuite rejoué le routeur corrigé, notamment 107/107 HTTP en R05-C-P3-R1. Ces résultats sont des preuves rapportées par le PO, pas des exécutions réalisées dans le conteneur de préparation.

## Analyse comparative
Le routeur initial amorce un kernel TEST pour la garde SQL, l’arrête, puis inclut public/index.php. R1 conserve ce kernel et appelle explicitement handle, send, terminate et shutdown (finally). Il normalise SCRIPT_FILENAME, SCRIPT_NAME, PHP_SELF et DOCUMENT_ROOT. Le lanceur ajoute -t public. Le diagnostic HTTP ajoute type MIME, taille et forme JSON sans imprimer le corps. Les deux diffs fournis sont extraits des archives R04 et R04-R1, sans modification.

Hypothèse principale : interaction entre le serveur CLI PHP et Symfony Runtime lors de l’inclusion du front controller, possiblement liée à SCRIPT_FILENAME. Hypothèses alternatives : sortie parasite ou autre différence de contexte de requête. Aucun corps fautif ni trace Runtime ne permet d’isoler une cause unique. Les changements simultanés empêchent d’attribuer la correction à une seule ligne. La cause exacte reste non démontrée ; ne pas la présenter comme certaine. Ne pas réinstaller l’ancien routeur dans le projet actif.

## Empreintes SHA-256 des archives sources (fichiers extraits)
| Fichier | R04 | R04-R1 |
|---|---|---|
| `http_r04.php` | `37584d92bfacde56c440f995ab80e9ab5991834f1def512cfcbfe9b6d87722c3` | `d6e565cde788a788e42627008d412b5d65d327511224f3666744e2e14d9ccfcd` |
| `http_r04_router.php` | `bc962955bd485e7e4e054f940aff73dffaf9071d66fa0ee0f4cb281f70656896` | `63c61d24294a16a58a69136182fef0c3498c06c66bb99b6a67a39a905020c486` |

## Recette de reproductibilité
Depuis backend, sans autre processus TEST, base sce_digital_test et stockage TEST vides :
1. php tests/Absence/router_r05d_check.php (contrôle statique de conformité aux deux sources R04-R1, normalisation CRLF/LF ; aucun accès SQL).
2. php -l tests/Absence/http_r04_router.php
3. php tests/Absence/http_r04.php --confirm-sce-digital-test (66 contrôles, sortie 0).
4. php tests/Absence/http_r05b.php --confirm-sce-digital-test (107 contrôles, sortie 0).
5. Vérifier les identifiants par lecture brute des journaux, les huit compteurs SQL, les triggers et le stockage TEST. Vérifier les schémas DEV/TEST et composer audit.
Ne pas exécuter les tests simultanément. Ne pas partager les journaux serveur bruts, tokens, cookies ou identifiants SQL. Aucun changement de configuration ni de privilèges requis.

## Décision proposée
Clôture opérationnelle de LT-004 après recette conforme et acceptation explicite de l’incertitude historique. Si une cause racine certaine est exigée, LT-004 reste ouverte et une reproduction instrumentée isolée est nécessaire. LT-005 (rapports structurés) reste R05-E. Aucun nouveau contrôle métier n’est revendiqué par ce dossier.
