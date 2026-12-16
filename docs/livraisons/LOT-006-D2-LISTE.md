# LOT 006-D2 — Liste des demandes de besoins

Livraison intermédiaire : liste seule, pagination 50, recherche serveur par référence, bénéficiaire, demandeur, projet, service et désignation, filtre brouillon/soumis. Les noms des demandes soumises proviennent du snapshot. Les brouillons utilisent les référentiels actuels. Aucun changement de périmètre NeedScope. Aucun nouveau package ni migration.

Écarts à la maquette : pas de panneau de détail, de sélection multiple, de filtre période/service/projet dédié ni de bouton de création dans cette livraison. Ces éléments ne sont pas simulés. D3-D5 restent à livrer.

Recette : tests backend existants en base isolée, recherche avec % et _, recherche de brouillon tiers impossible, filtre et pagination, noms historiques, état vide, erreurs HTTP, mobile, lint/build. Ne pas considérer ces tests comme exécutés.
