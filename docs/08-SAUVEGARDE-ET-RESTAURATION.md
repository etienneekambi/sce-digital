# Sauvegarde et restauration

**Référence :** E-05 · **Date :** 15 décembre 2026 · **État :** socle LOT 005, avant fusion Git.

## Sauvegarde locale
Exemple PowerShell adapté au poste XAMPP (authentification locale à adapter, jamais de mot de passe dans la ligne de commande) :
```powershell
$dump = 'C:\xampp\mysql\bin\mysqldump.exe'
$backup = 'C:\xampp\backups\sce-digital\sce_digital_avant_livraison.sql'
& $dump -u root --single-transaction --result-file=$backup sce_digital
if ($LASTEXITCODE -ne 0) { throw 'Echec sauvegarde' }
Get-Item $backup
Get-FileHash $backup -Algorithm SHA256
```
Choisir un nom horodaté unique. Vérifier le marqueur de fin du dump, protéger le fichier hors dépôt, appliquer une rétention et une copie externe chiffrée en production.

## Restauration contrôlée
1. Vérifier empreinte, taille et absence d'instructions CREATE/DROP DATABASE, USE ou références qualifiées vers la base principale.
2. Créer une base temporaire distincte et un compte temporaire doté de droits uniquement sur celle-ci.
3. Importer via mysql avec ce compte et `--database` explicite ; contrôler code retour 0.
4. Vérifier tables, migrations, compteurs et intégrité ; tester les fonctions critiques si possible.
5. Supprimer uniquement le compte et la base temporaires ; vérifier que les bases de travail et le dump subsistent.

## Preuve du 15 décembre
Dump `sce_digital_avant_005_E_20261215_130321.sql`, 18 451 octets, SHA256 `4E8DF0D42343F203AA0077C1173676D4CACD1A50BAF1027DC1CBB763FAE8ECF7`. Import isolé réussi, compteurs concordants 7/19/48/1/0/5 (comptes non supprimés, permissions, attributions, départements, projets, migrations). Nettoyage confirmé : zéro compte temporaire, base de restauration supprimée, sauvegarde conservée. Réserve : sortie CHECK TABLE role_permission tronquée ; 48 attributions confirmées. Pas de preuve de comparaison ligne à ligne ni de restauration de pièces jointes. RPO/RTO de production à définir.
