# API HTTP

**Référence :** E-05 · **Date :** 15 décembre 2026 · **État :** socle LOT 005, avant fusion Git.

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
