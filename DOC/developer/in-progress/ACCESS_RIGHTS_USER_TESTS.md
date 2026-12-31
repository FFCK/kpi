# Affichage des droits admin2 — tests utilisateurs

Spec : [FEATURE_ACCESS_RIGHTS_DISPLAY.md](../../specs/FEATURE_ACCESS_RIGHTS_DISPLAY.md). À passer en dev ou en préprod
avec un compte de profil principal 1 disposant de mandats (ou d'un mandat de test) de niveaux 2, 3, 5 et 7.
Recette du 2026-12-30 : tout passe sauf T2, T4, T7 et T10, corrigés et **à repasser**. Ensuite, déplacer ce fichier dans
`archive/features/`.

## Mode droits

- [x] T1 — Sans rien activer, parcourir les pages habituelles : aucun changement visible.
- [ ] T2 — Menu utilisateur > « Afficher les droits » : des pastilles apparaissent (menu, tuiles, boutons, colonnes) ;
      libellés courts (Matchs `≤9`, colonnes Publié et Imprimé `≠7`).
- [x] T3 — Survoler une pastille (ordinateur), la toucher (téléphone ou tablette) : noms des profils et condition ;
      l'action voisine n'est pas déclenchée.
- [ ] T4 — Déplier « Droits de cette page » sur Compétitions, Matchs et Classements : la liste est complète, et les deux blocs
      de tête de page sont violets.
- [x] T5 — Recharger la page : le mode reste activé. Le désactiver : les pastilles disparaissent.
- [x] T6 — Menu et tableaux lisibles avec les pastilles, sur ordinateur (1280 px et plus) et téléphone, en clair et
      en sombre, en FR et en EN.
- [ ] T7 — Avec un compte de profil 2, ou sous un mandat 2 : ni interrupteur, ni pastille.

## Matrice des droits

- [x] T8 — Administration > Droits > Matrice : les lignes correspondent à ta connaissance des droits.
- [x] T9 — Filtrer sur le profil 7 puis 10 ; rechercher « evenement » (sans accent).
- [ ] T10 — Avec un profil 2, ou sous un mandat 2, saisir l'URL `/admin2/access-rights` : retour à l'accueil.

## Non-régression des droits (mandats du compte de profil 1)

- [x] T11 — Mandat 3 : menus, boutons des compétitions (modifier oui, créer et supprimer non), ni pastille ni
      interrupteur.
- [x] T12 — Mandat 5 : contrôle équipement accessible, désignations d'une journée visibles.
- [x] T13 — Mandat 7 : pas de Documents, colonnes Publié et Imprimé absentes des matchs, Poule et Tirage absentes
      des équipes d'une compétition en attente.
- [x] T14 — Profil 9 (compte table de marque) : Matchs, saisie des scores et console de scoring ; pas de verrouillage.
- [x] T15 — Profil 10 : page Équipes et contrôle équipement, feuilles de présence des équipes.

## Corrections E4 et E5

- [x] T16 — Profil 3 : `/admin2/events` renvoie à l'accueil ; profil 2 : la page fonctionne.
- [x] T17 — Profil 1 sous mandat 2 : pas de suppression d'événement ni de groupe, pas de « Menu / Accueil /
      Redirections / Catégories » du site, pas de mot de passe forcé. Sans mandat : tout revient.

## Arbitrages D1 à D3

- [x] T18 — Profil 2 : supprimer une compétition vide (bouton, puis suppression en masse) réussit.
- [x] T19 — Classement par phases, compétition en cours : profil 4 peut retirer une équipe sans match ; profils 5
      et 6 n'ont pas le bouton.
- [x] T20 — Profil 3 : aucune entrée vers l'association des journées, `/admin2/events/{id}/gamedays` renvoie à
      l'accueil ; profil 2 : association et dissociation réussissent.
- [x] T21 — Profil 9 : sur la feuille de match, « Initialiser depuis la feuille d'équipe » et l'ajout d'un joueur
      fonctionnent ; pas de lien vers la feuille d'équipe, et son URL renvoie à l'accueil.

