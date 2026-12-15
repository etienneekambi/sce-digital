# API HTTP

**Référence :** 006-C6-05 · **Date :** 15 décembre 2026 · **État :** backend des besoins validé en recette ; versionnement 006-C en attente.

## Conventions
JSON, même origine, cookie de session, en-tête CSRF pour les mutations. 200 succès, 201 création, 400 format invalide, 401 non authentifié, 403 interdit, 404 absent, 409 conflit, 422 valeur métier invalide, 429 limitation, 503 service indisponible selon route. Les réponses sensibles sont no-store. Ne pas journaliser les mots de passe temporaires.

## Inventaire des routes (extrait des contrôleurs)
| Méthode | Route | Action |
|---|---|---|
| GET | `/api/admin/users` | `users` |
| POST | `/api/admin/users` | `create` |
| PATCH | `/api/admin/users/{id}` | `update` |
| PUT | `/api/admin/users/{id}/roles` | `roles` |
| PUT | `/api/admin/users/{id}/active` | `active` |
| DELETE | `/api/admin/users/{id}` | `delete` |
| POST | `/api/admin/users/{id}/reset-password` | `reset` |
| GET | `/api/admin/audit` | `audit` |
| GET | `/api/auth/csrf` | `csrf` |
| POST | `/api/auth/login` | `login` |
| GET | `/api/auth/me` | `me` |
| GET | `/api/profile` | `profile` |
| GET | `/api/auth/permissions` | `permissions` |
| GET | `/api/auth/session` | `session` |
| POST | `/api/auth/activity` | `activity` |
| POST | `/api/auth/logout` | `logout` |
| POST | `/api/profile/password` | `password` |
| GET | `/api/health` | `__invoke` |
| GET | `/api/admin/permissions/catalog` | `catalog` |
| GET | `/api/admin/permissions/roles` | `roles` |
| PUT | `/api/admin/permissions/roles/{role}` | `replace` |
| GET | `/api/admin/permissions/users` | `users` |
| GET | `/api/admin/permissions/users/{id}` | `userDetail` |
| PUT | `/api/admin/permissions/users/{id}` | `replaceUser` |
| POST | `/api/admin/permissions/roles/{role}/restore` | `restoreRole` |
| POST | `/api/admin/permissions/users/{id}/restore` | `restoreUser` |
| GET | `/api/admin/referentials/{kind}` | `list` |
| POST | `/api/admin/referentials/{kind}` | `create` |
| PUT | `/api/admin/referentials/departments/{id}/assignments` | `assign` |
| PUT | `/api/admin/referentials/{kind}/{id}` | `update` |
| DELETE | `/api/admin/referentials/{kind}/{id}` | `delete` |

## Contrats principaux
| Opération | Corps JSON |
|---|---|
| login | email, password |
| changement de mot de passe | currentPassword, newPassword |
| création compte | email, firstName, lastName, jobTitle, phonePrimary ; optionnels phoneSecondary, departmentId, sessionTimeout, roles |
| PATCH compte | champs de profil autorisés, hors roles |
| roles compte | roles: liste de codes |
| active compte | active: booléen |
| droits rôle | permissions: liste, version: chaîne retournée par GET |
| droits individuels | exceptions: liste de {code,effect}, version |
| restauration droits | version |
| référentiel | code, name, description, responsibleId, active |
| affectation | userId, expectedDepartmentId (null ou ID), attach (booléen) |

GET auth/permissions retourne `{"permissions":[...]}`. GET catalogue retourne code, label, category ; GET rôles retourne droits et version par rôle. GET détail individuel expose inherited, exception, effective, editable et version. Création et reset de compte retournent un mot de passe temporaire à transmettre par canal sûr. Les lectures administratives de permissions requièrent permission.manage ; mutations double droit. Les affectations requièrent referential.manage, user.manage et permission.manage. Les contrats exacts et contraintes restent définis par les contrôleurs et services ; cet inventaire n'est pas une spécification OpenAPI exhaustive.

## Demandes de besoins — LOT 006-C
| Méthode | Route | Fonction |
|---|---|---|
| GET | `/api/needs` | Liste paginée selon périmètre |
| GET | `/api/needs/{id}` | Détail autorisé |
| GET | `/api/needs/beneficiaries?q=bru` | Suggestions actives, 2 caractères minimum, 15 maximum |
| GET | `/api/needs/referentials` | Référentiels de saisie |
| POST | `/api/needs` | Création brouillon, 201 |
| PUT | `/api/needs/{id}` | Modification brouillon, 200 |
| DELETE | `/api/needs/{id}` | Suppression brouillon, 204 |
| POST | `/api/needs/{id}/submit` | Soumission, 200 |

Installation à la racine. Aucun changement de schéma. Les routes POST /api/needs, PUT /api/needs/{id}, DELETE /api/needs/{id}, POST /api/needs/{id}/submit utilisent la session et X-CSRF-Token existants. POST/PUT acceptent projectId (entier), beneficiary (texte si aucun bénéficiaire lié), beneficiaryUserId (entier ou null), projectManagerName (texte ou null), items (liste de 0 à 100 objets designation, quantity, unit, unitPrice). Quantité et prix sont des chaînes décimales, prix entier ou null. PUT exige version (entier). DELETE et submit exigent un objet JSON {"version":1}. Les réponses d’écriture donnent id, version, status et reference à la soumission; DELETE 204. GET détail reste le contrat de lecture C1 (noms SQL, montants DECIMAL sous forme de chaînes). Le client doit retirer le suffixe .00 des prix avant réenvoi. Le département est dérivé du compte; projet actif obligatoire; responsable manuel si absent, obligatoire à la soumission. Au moins une ligne à la soumission. Les écritures sont réservées à l’auteur avec request.create. Les brouillons avec pièces jointes ne peuvent être modifiés/supprimés avant intégration du lot E. Audit événementiel dans permission_audit_log (identifiant, état, version, référence), pas de journal complet des valeurs des brouillons. Les verrous globaux existants sont conservés. Limite JSON existante 16 Kio. Les tests HTTP et de concurrence sont désormais réussis. Le contrat détaillé des réponses GET doit être vérifié dans les sources avant intégration React ; aucun exemple de réponse non inspecté n'est inventé ici.
