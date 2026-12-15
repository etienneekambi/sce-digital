# Sécurité

**Référence :** E-05 · **Date :** 15 décembre 2026 · **État :** socle LOT 005, avant fusion Git.

## Authentification et sessions
Mot de passe haché via Symfony, limitation de connexion, cookie HttpOnly, SameSite=Lax et Secure automatique. CSRF sur connexion et mutations authentifiées (jeton api). Aucun JWT en localStorage. Inactivité configurable 5–120 min, défaut 30 ; plafond absolu 12 h. GET session ne prolonge pas la session ; POST activity signale une activité réelle. `security_version` permet de révoquer les sessions lors de mutations sensibles. Le changement obligatoire de mot de passe limite les opérations accessibles.

## Autorisations
Le voter `PERMISSION_` contrôle les droits globaux ; les services revérifient les droits sensibles sous verrou. DENY individuel prioritaire sur ALLOW puis héritage, contraintes métier prioritaires sur les exceptions. Les mutations de droits exigent user.manage et permission.manage. Le garde-fou C2 conserve au moins un administrateur actif, non supprimé, sans changement obligatoire, possédant les deux droits effectifs. Refus 409 si l'invariant est violé. Les rôles persistés sont normalisés et validés. Les droits par ressource seront ajoutés avec les demandes.

## Intégrité et audit
Protocole de verrouillage commun : catalogue, comptes, attributions par rôle, exceptions. Révision persistante pour détecter les formulaires périmés ; 409 en cas de conflit. Les changements administratifs sont audités sans mots de passe. Suppression logique des comptes. Les responsables de département/projet doivent être libérés avant désactivation ou suppression. Les référentiels ne sont supprimables que sans référence ni responsable.

## Exploitation et réserves
La conservation PHP de session est configurée à 7200 s, inférieure au plafond applicatif 43200 s : vérifier le stockage et le nettoyage avant production. Les verrous de lecture restent à optimiser. Le journal est protégé par l'application, pas déclaré inviolable au niveau DBA. Préproduction : HTTPS, APP_ENV=prod, APP_DEBUG=0, secrets uniques, droits DB minimaux, en-têtes HTTP, cookies Secure, sauvegarde et restauration, journalisation et tests de charge. Aucun test d'intrusion complet n'est revendiqué.
