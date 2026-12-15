# Installation et exploitation locale

**Référence :** 006-C6-05 · **Date :** 15 décembre 2026 · **État :** backend des besoins validé en recette ; versionnement 006-C en attente.

## Prérequis observés
Windows/PowerShell, PHP 8.3.37 avec PDO MySQL, Composer 2.11.4, Symfony CLI 5.23.0, MariaDB 10.11.19, Node 26.15.0, npm 11.21.3. Versions de recette, pas des minima universels.

## Installation
Cloner le dépôt autorisé, puis depuis sa racine :
```powershell
Set-Location backend
composer install
php bin/console about
php bin/console doctrine:query:sql "SELECT DATABASE() AS db"
```
Créer/configurer une base dédiée et `backend/.env.local` avec DATABASE_URL et APP_SECRET propres à l'environnement. Ne jamais copier les secrets dans Git. Vérifier la base cible avant toute migration. Sur une base existante, sauvegarder d'abord.
```powershell
php bin/console doctrine:migrations:status
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console doctrine:schema:validate
php bin/console list app
```
Utiliser la commande de création d'administrateur disponible (consulter son aide) ; initialiser les permissions uniquement selon le catalogue et les migrations, sans rétablir des droits révoqués. Démarrer Symfony localement sur 127.0.0.1:8000. Dans un second terminal :
```powershell
Set-Location C:\xampp\htdocs\sce-digital\frontend
npm ci
npm run dev
```
Ouvrir http://localhost:5173 ; contrôler /api/health. En cas de cache compilé obsolète après remplacement de sources : `php bin/console cache:clear --env=dev` puis `php bin/console lint:container --env=dev`.

## Contrôles avant livraison
`composer validate --strict`, `composer audit`, `php bin/console lint:yaml config`, `php bin/console lint:container`, `php bin/console doctrine:schema:validate`, `npm run lint`, `npm run build`, `npm audit`. Voir le protocole PHPUnit séparé. Ne pas exposer le serveur de développement à Internet.

## Prévention du cache obsolète
Avant remplacement de sources backend, arrêter le serveur local, vérifier le port 8000, vider/réchauffer le cache dev, valider le conteneur, puis redémarrer. Contrôler /api/health (200) et /api/auth/me sans session (401) directement et via Vite. Ne pas tuer un processus non identifié.
