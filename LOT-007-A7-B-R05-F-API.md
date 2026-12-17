# Contrat API — intégration React A7-C

Contrat relevé dans les contrôleurs et services livrés A7-B/R05-A/B. Session même origine, cookies de session, jeton API via GET /api/auth/csrf (champ token), en-tête X-CSRF-Token pour POST. Ne pas stocker le jeton dans localStorage. Ne pas déduire les droits de l'affichage seul.

| Méthode | Route | Succès |
|---|---|---|
| GET | /api/absences/referentials | 200 |
| POST | /api/absences | 201 |
| GET | /api/absences | 200 |
| GET | /api/absences/{id} | 200 |
| GET | /api/absences/{id}/actions | 200 |
| POST | /api/absences/{id}/decisions | 200 |
| GET | /api/absences/{id}/attachment | 200 binaire |
| GET | /api/absences/{id}/decisions/{decisionId}/attachment | 200 binaire |

Liste : q, status, type, from, to, page, sort (recent/oldest). Dates YYYY-MM-DD, page >=1 jusqu'à 9999, pageSize 20. Retour items,total,page,pageSize. Statuts submitted,in_review,complement_required,approved,rejected; types days,hours. Ligne : id,reference,type,reason,requester,department,start,end,resume,submittedAt,workingDays,durationMinutes,status,validationStep,version. Dates locales Africa/Douala, format YYYY-MM-DD HH:mm; fin en jours inclusive à l'affichage. Détail ajoute comment,attachment,decisions. Métadonnées fichier name,mimeType,sizeBytes; décision id,attachment,step,decision,comment,createdAt. Aucun chemin physique. Le détail actuel ne fournit pas le nom de l'acteur de décision : ne pas l'inventer dans React.

Actions : {id,version,actions:[{action,commentRequired,attachmentAllowed}]}. Utiliser exclusivement les actions renvoyées. POST JSON {version:1,action:"approve",comment:null}. Multipart : champ payload contenant le même JSON et attachment optionnel (un fichier PDF/JPEG/PNG, max 10 Mio, uniquement complement). Ne pas fixer manuellement Content-Type multipart dans fetch. Retour {id,decisionId,status,validationStep,version}. Commentaire max 2000 caractères Unicode, obligatoire selon action. Après succès invalider liste/détail/actions et recharger. En 409 recharger et demander confirmation avant nouvelle décision, jamais de rejeu automatique.

| Profil / situation | Actions possibles sous réserve des droits et de l'état |
|---|---|
| Chef configuré, étape 1 | approve, unfavorable, request_complement |
| DO, étape 2 | approve, reject, request_complement |
| DO, étape 1 sans chef disponible | take_over |
| DG, étape 3 | approve, reject, request_complement |
| DG avec droit override | override_approve, override_reject selon état; rejet DO arbitrable uniquement par override_approve |
| Demandeur, complément attendu | complement, close_for_resubmit |
| Demande approuvée | aucune décision |

Pas d'auto-validation; demande du chef directement DO; DG/DO ne soumettent pas. Un changement de période exige clôture et nouvelle soumission. Le serveur revalide droits, état, version, chevauchement et commentaire à chaque POST. La liste des actions ne garantit pas qu'une décision future réussira.

Erreurs JSON {error: string}: 400 structure/filtres, 401 session, 403 droits/CSRF, 404 hors périmètre ou absent, 409 conflit/version/état, 415 format, 422 validation, 503 indisponibilité. Afficher un message adapté; ne pas afficher de trace brute. En 401 retour authentification; en 403 pas de contournement; en 503 pas de rejeu automatique de mutation. Téléchargement octet-stream, Content-Disposition attachment, no-store, nosniff; traiter les erreurs JSON avant de créer un blob. Révoquer les URL objet après usage. Pas de prévisualisation HTML active.

A7-C devra respecter les maquettes PO, sans modifier les règles ci-dessus ni inventer de données. Les besoins de données supplémentaires (acteur, libellés du circuit, etc.) nécessitent un contrat explicite et une recette ciblée.
