# Recette transactionnelle A7-A — phase 1
Extraire à la racine du projet. Aucun fichier métier remplacé. Arrêter les autres processus utilisant la base TEST. Depuis backend :

    php tests/Absence/transaction_check.php --confirm-sce-digital-test

Le script impose le kernel test, MariaDB, le nom exact sce_digital_test et trois compteurs métier à zéro avant toute écriture. Les données fictives sont insérées dans une transaction externe et annulées dans finally. Les compteurs AUTO_INCREMENT peuvent néanmoins avancer. Ne pas utiliser une base partagée. Les droits fictifs ne constituent pas une validation du paramétrage réel des rôles.

Après exécution, vérifier les trois compteurs à zéro et le schéma. En cas d'échec, transmettre la sortie, ne pas relancer aveuglément. Ce test couvre les transitions, la persistance, les refus et l'audit dans une transaction avec savepoints. Il ne valide pas les commits indépendants, la concurrence multi-connexion, les erreurs injectées après écriture, ni les fichiers de complément. Ces scénarios restent à réaliser en phase 2 avant clôture A7-A. Le chemin du chef vers DO utilise actuellement take_over explicite, pas un routage automatique à la soumission.
