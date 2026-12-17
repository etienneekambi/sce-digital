# LOT 007-A7-A-RT-P2

Extract at project root. Stop all other TEST consumers. Use only the disposable sce_digital_test schema. Requires proc_open, PHP CLI and MariaDB CREATE/DROP TRIGGER privileges. The script refuses nonempty business/security fixture tables and existing triggers; it preserves existing permission catalog/grants and absence sequence rows. No migration or business code replacement.

From backend:

    php -l tests/Absence/transaction_p2.php
    php tests/Absence/transaction_p2.php --confirm-sce-digital-test

Do not run the worker mode manually. Parent holds the permission lock, starts an independent PHP process, commits the first decision and expects HTTP-domain 409 from the contender. Worker activity while locked is an indirect indication of waiting, not a server lock instrumentation measurement. A temporary trigger injects a failure on the audit insert; the script checks rollback and retry. The trigger is removed in finally. Attachment tests use minimal synthetic PDF bytes, not a full document parser. The period-change test checks close and resubmit as two operations.

After execution verify counts, schema DEV and TEST, and absence of the temporary trigger:

    php bin/console doctrine:query:sql "SELECT DATABASE() AS database_name, (SELECT COUNT(*) FROM app_user) AS total_users, (SELECT COUNT(*) FROM absence_request) AS total_absences, (SELECT COUNT(*) FROM need_request) AS total_needs" --env=test
    php bin/console doctrine:query:sql "SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()" --env=test
    php bin/console doctrine:schema:validate --env=test
    php bin/console doctrine:schema:validate --env=dev

The fixture rows are committed then removed in finally, not rolled back globally. Auto-increment counters may advance. An abrupt process kill or storage/cleanup failure may leave fixtures, a trigger or blobs; do not rerun blindly, report the output. Filesystem and DB writes are not one atomic transaction; a blob written before a failed DB write may remain orphaned. This script does not inject a failure during attachment storage. Syntax checked only in delivery environment; actual MariaDB integration must be executed locally. No concurrency throughput benchmark or API coverage is claimed.
