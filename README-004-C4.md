# SCE DIGITAL — Lot 004-C4

## Moteur de résolution des permissions

Date de recette : 13 décembre 2026
Branche : feature/dashboard
Commit de référence : f7977ab
Statut : recette validée, versionnement en cours.

## 1. Objectif

Implémenter un moteur centralisé, sécurisé et performant
de résolution des permissions dynamiques.

Le moteur exploite les 18 permissions et les 47
affectations initiales introduites dans le lot C3.

## 2. Architecture

Fichiers de production :

- backend/src/Security/Permission/PermissionSource.php
- backend/src/Security/Permission/DatabasePermissionSource.php
- backend/src/Security/Permission/PermissionResolver.php

Fichiers de tests :

- backend/tests/Security/PermissionResolverTest.php
- backend/tests/Security/PermissionResolverIntegrationTest.php
- backend/tests/Security/PermissionResolverSqlCountTest.php

Technologies :

- Symfony 7.4
- PHP 8.3
- Doctrine DBAL
- MariaDB 10.11
- PHPUnit 12.5.48

## 3. Contrat du moteur

    isGranted(?User $user, string $code): bool
    effectivePermissions(?User $user): array

Le moteur retourne les permissions effectives,
triées et dédupliquées.

Les rôles sont cumulables.
Aucun cache persistant des permissions.
Les affectations sont relues à chaque résolution admissible.

## 4. Priorité des règles

1. Contraintes impératives de sécurité.
2. Exception individuelle DENY.
3. Exception individuelle ALLOW.
4. Permissions héritées des rôles.
5. Refus par défaut.

Les comptes absents, non persistés, désactivés ou soumis
au changement obligatoire de mot de passe sont refusés.

Les permissions inconnues sont refusées.

## 5. Contraintes impératives

- DG et DO : interdiction de créer des demandes.
- Dérogation : réservée au DG.
- Instructions : réservées aux assistants non directeurs.
- Gestion des permissions : réservée aux administrateurs.
- Aucun contournement par exception individuelle ALLOW.
- Aucun droit accordé par défaut en cas d'erreur DBAL.

Les contraintes liées aux ressources métier devront
être appliquées lors de l'intégration des API et voters.

## 6. Recette automatisée

| Suite | Tests | Assertions |
|---|---:|---:|
| Tests unitaires | 15 | 61 |
| Tests d'intégration | 14 | 270 |
| Instrumentation SQL | 7 | 178 |
| Total | 36 | 509 |

Taux de réussite : 100 %.

## 7. Performance locale

Mesures sur 100 résolutions :

| Indicateur | Mesure | Objectif |
|---|---:|---:|
| Médiane | 1,865 ms | 5 ms |
| P95 | 2,317 ms | 15 ms |
| Maximum | 6,976 ms | 50 ms |

Instrumentation SQL :

- 106 résolutions instrumentées.
- 104 exécutions SQL.
- Une requête par résolution admissible testée.
- Aucune requête pour les deux cas inadmissibles testés.

Les mesures locales ne constituent pas une garantie
de performance en production sous charge concurrente.

## 8. Reproduction des tests

Depuis le répertoire backend :

    php vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php --testdox tests/Security/PermissionResolverTest.php

Pour les tests d'intégration et d'instrumentation :

- Créer une base isolée sce_digital_recette_c4_test.
- Configurer temporairement DATABASE_URL avec le nom
  sce_digital_recette_c4, sans suffixe.
- Symfony ajoute automatiquement le suffixe _test.
- Vérifier impérativement la base effective.
- Exécuter les migrations en environnement test.
- Vérifier les 18 permissions et les 47 affectations.
- Exécuter les suites de tests.
- Restaurer DATABASE_URL après la recette.

Commande consolidée :

    php vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php --testdox tests/Security

Ne jamais exécuter les tests d'intégration
sur la base principale.

## 9. Non-régression

- Backend et dépendances : 13/13.
- API et sécurité : 29/29.
- Frontend et responsive : 16/16.
- Intégrité Git et base : 4/4 blocs.
- ESLint : code 0.
- Build frontend : code 0.
- Audit Composer : aucune vulnérabilité signalée.
- Audit npm : aucune vulnérabilité signalée.
- Sources frontend inchangées.
- Aucune nouvelle migration.
- Aucun changement des dépendances.

Réserve documentaire non bloquante :
les tailles finales des ressources JS et CSS ne figurent
pas dans le journal transmis. Leur égalité exacte avec
la référence C3 n'est donc pas certifiée.

## 10. Intégrité des données

Base principale : sce_digital

- Permissions : 18.
- Affectations par rôle : 47.
- Exceptions individuelles : 0.
- Journaux d'audit : 0.
- Utilisateurs : 1.
- Administrateur actif : oui.
- Changement obligatoire du mot de passe : non.
- Délai d'inactivité administrateur : 30 minutes.
- Surcharge DATABASE_URL : absente.
- Bases temporaires de recette : supprimées.

## 11. Registre des anomalies et écarts

| Référence | Description | Statut |
|---|---|---|
| AN-004-C4-001 | PHPUnit absent et installation bloquée | Clôturée |
| AN-004-C4-002 | Surcharge DATABASE_URL non restaurée initialement | Clôturée |
| AN-004-C4-003 | Nom physique de colonne SQL incorrect | Clôturée |
| EC-004-C4-001 | Base de recette non suffixée créée en complément | Clôturé |
| EC-004-C4-002 | Archive de sources présente dans le dépôt | Clôturé |
| PV-004-C4-004 | Périmètre Git à confirmer | Clôturé |

L'extension PHP ZIP a été activée pour permettre
l'installation des dépendances de développement.

La cause initiale de l'absence de PHPUnit
n'a pas été formellement établie.

## 12. Limites et travaux suivants

- Intégration du moteur aux contrôles d'accès HTTP.
- Contrôle de la fraîcheur des rôles entre requêtes.
- Contrôles d'accès aux ressources métier.
- Exposition des permissions effectives au frontend.
- Navigation dynamique selon les droits.
- Administration des permissions.
- Journalisation des modifications de droits.
- Prévention des escalades de privilèges.
- Traitement HTTP des indisponibilités de la base.

L'indisponibilité DBAL a été simulée pendant les tests.
Une panne réelle de la base reste à tester.

Le moteur de résolution seul ne constitue pas
une autorisation complète des opérations métier.

## 13. Versionnement

Commit prévu :

feat(permissions): implement secure permission resolution engine

Branche cible : feature/dashboard.

Aucune fusion vers main dans le cadre du lot C4.
