# R04 — Recette HTTP intégrée
Extraire à la racine. Depuis backend, arrêter les autres consommateurs de sce_digital_test. PHP CLI avec curl, proc_open et port local 18764 libre. Base TEST vide des données métier. Ne pas exposer le serveur à un réseau. Le script lance son propre serveur PHP sur 127.0.0.1 et le termine dans finally. Le routeur de recette vérifie un secret éphémère et la base avant de déléguer au véritable public/index.php. Aucun changement de firewall ou de contrôleur.

php -l tests/Absence/http_r04.php
php -l tests/Absence/http_r04_router.php
php tests/Absence/http_r04.php --confirm-sce-digital-test

Vérifier le code de sortie et le journal. Le journal du serveur est conservé dans le dossier temporaire (ne pas publier sans inspection). Le script crée cinq comptes fictifs, restaure les habilitations et séquences, supprime les demandes, audits et fichiers référencés. Les auto-incréments, sessions et caches de TEST peuvent subsister. En cas d'arrêt forcé, ne pas relancer avant inspection. Ne jamais exécuter avec une autre base. Aucun test de charge ni de téléchargement de complément. Session révoquée testée, pas expiration temporelle. Pas de concurrence HTTP simultanée (déjà testée au niveau service). Le serveur PHP local ne valide pas la configuration HTTPS de production. Aucun test réel exécuté par le fournisseur du ZIP; syntaxe uniquement.
