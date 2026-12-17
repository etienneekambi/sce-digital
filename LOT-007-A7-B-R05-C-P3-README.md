# R05-C-P3 — Recette ciblée du commit incertain

Prérequis : P2 validée, PHP CLI, MariaDB, base sce_digital_test et stockage test vides, aucune recette concurrente. Le compte SQL doit pouvoir terminer ses propres connexions (KILL CONNECTION). Ne jamais utiliser en production.

Nouveau fichier uniquement : backend/tests/Absence/transaction_r05c_p3.php. Aucun changement applicatif. Rejoue les 49 contrôles P2 et ajoute 13 contrôles (62 au total). Les nouveaux contrôles sont numérotés 40 à 52.

Deux connexions dédiées sont interrompues : avant COMMIT (échec réel), puis après COMMIT réussi (modèle de confirmation perdue). Le second cas ne reproduit pas une perte réseau entre le serveur et le client pendant COMMIT. La compensation réelle est appelée sur la connexion interrompue, puis une connexion indépendante vérifie la référence et l'audit. La réconciliation en simulation puis en application vérifie la conservation ou la suppression du blob selon l'état SQL. Les fichiers de test seuls sont artificiellement vieillis. Le test hérite des gardes et du nettoyage P2.

Exécution depuis backend : php tests/Absence/transaction_r05c_p3.php --confirm-sce-digital-test

Attendu : 62 checks passed, exit 0. Puis rejouer http_r05b.php (107), vérifier les huit compteurs SQL, les triggers et le stockage, les schémas DEV/TEST et composer audit.

Limites : pas de proxy réseau injectant une perte de réponse COMMIT, pas de panne électrique ni de saturation réelle du disque. Aucun test MariaDB exécuté dans l'environnement de fabrication du ZIP. Ne pas confondre ce modèle avec une garantie d'atomicité distribuée. En cas d'échec, conserver les journaux et ne pas supprimer manuellement les fichiers.
