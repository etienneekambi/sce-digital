# AN-007-A7-002 — Correctif R1
Remplacer uniquement backend/tests/Absence/transaction_check.php par extraction à la racine du projet. Aucun changement métier, migration ou dépendance.
Le constructeur AbsenceSubmission reçoit désormais le service AbsenceAttachmentStore (sixième argument), partagé avec AbsenceDecisionService. Le scénario de demande du chef vérifie le routage direct à l'étape 2, conformément au code A7-A, puis l'approbation DO. Les refus affichent le statut attendu et obtenu.
Exécuter depuis backend :
- php -l tests/Absence/transaction_check.php
- php tests/Absence/transaction_check.php --confirm-sce-digital-test
- php bin/console doctrine:query:sql "SELECT DATABASE() AS database_name, (SELECT COUNT(*) FROM app_user) AS total_users, (SELECT COUNT(*) FROM absence_request) AS total_absences, (SELECT COUNT(*) FROM need_request) AS total_needs" --env=test
- php bin/console doctrine:schema:validate --env=test
- php bin/console doctrine:schema:validate --env=dev
Syntaxe vérifiée, exécution Symfony/MariaDB non réalisée dans le conteneur. La concurrence et les commits indépendants restent hors de cette phase.
