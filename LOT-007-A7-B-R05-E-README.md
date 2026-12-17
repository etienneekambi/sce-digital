# R05-E — Rapports JSON
Extraire à la racine. Aucun fichier existant remplacé. Depuis backend, exécuter successivement :

```
php tests/Absence/report_r05e_check.php
php tests/Absence/http_r04_json.php --confirm-sce-digital-test
php tests/Absence/http_r05b_json.php --confirm-sce-digital-test
php tests/Absence/transaction_r05c_p3_json.php --confirm-sce-digital-test
```

Attendus : 12, 66, 107, 68 contrôles, codes de sortie 0. Les trois rapports sont dans var/recipe-reports, noms uniques. Ne pas exécuter les suites simultanément. Base TEST dédiée vide requise. Les workers transactionnels ne génèrent pas de rapport indépendant. Les scripts originaux restent inchangés.

Le JSON contient les identifiants numériques, résultats, durées entre points de contrôle (pas la durée isolée de chaque assertion), durée totale, identifiant de run, anomalies de séquence et codes d'erreur génériques. Aucun libellé dynamique, message d'exception brut, cookie ou jeton n'est copié dans le JSON. Le code de sortie attendu doit être comparé au code réel du processus. Un arrêt brutal du processus ou une panne du stockage peut empêcher la publication du rapport : absence de rapport = recette non validée. Publication par fichier temporaire puis renommage dans le même répertoire. Les journaux console historiques ne sont pas modifiés. Ne pas versionner les rapports. Les tests intégrés MariaDB restent à exécuter sur le poste du PO.
