# Spécification — Affichage des droits dans admin2 (mode droits et matrice)

**Statut : validée le 2026-12-28, implémentée (lots 1 à 3)** ; [tests utilisateurs](../developer/in-progress/ACCESS_RIGHTS_USER_TESTS.md) à passer.

Documents liés : [DROITS_PAR_PROFIL.md](DROITS_PAR_PROFIL.md), [PROFILE_ROLES.md](../developer/reference/PROFILE_ROLES.md).

## 1. Besoin

Le profil 1 veut voir, sur chaque fonctionnalité d'admin2 (app4), quels profils y ont accès, sans alourdir
l'interface quotidienne.

Deux moyens :

1. un **mode droits**, désactivé par défaut, qui affiche des pastilles sur les éléments protégés ;
2. une **page matrice des droits**, qui liste toutes les permissions.

Les deux sont alimentés par une **table unique des permissions**, qui décide aussi de l'affichage des éléments :
une pastille ne peut donc pas contredire le comportement d'app4.

## 2. Périmètre

Inclus : app4 (menus, pages, boutons d'action, colonnes, champs et blocs dont la visibilité ou l'activation dépend
du profil ou d'une capacité).

Exclus :
- les contrôles d'api2 (inchangés ; les pastilles décrivent l'interface, pas l'API) ;
- le périmètre (saisons, compétitions, clubs, journées autorisés) et son application ;
- les règles sur les valeurs (ex. quels niveaux un utilisateur peut attribuer à un autre) : elles sont décrites en
  note dans la matrice, sans entrer dans la table ;
- la modification des droits depuis l'interface (la matrice est en lecture seule) ;
- l'export de la matrice.

La migration vers la table est un refactoring à comportement constant, **sauf** les corrections décidées aux
§ 8 (E4, E5) et § 10 (D1 à D3).

**Règle permanente** : toute nouvelle fonctionnalité, ou toute modification d'un droit, met à jour la table et
vérifie la concordance avec le contrôle d'api2 de la même action (reprise dans `CLAUDE.md` et la Definition of Done).

## 3. Table des permissions

`sources/app4/utils/permissions.ts`, sans import Nuxt (testable avec Vitest).

Chaque entrée a :

| Champ | Contenu |
|---|---|
| clé | `<page>.<action>`, ex. `rankings.unpublish` |
| `profiles` | liste explicite des niveaux (1 à 10) |
| `capability` | capacité qui ouvre aussi le droit (`editor`), facultatif |
| `condition` | clé i18n d'une condition d'état (ex. « compétition au statut ON »), facultatif |

Le libellé (`rights.perm.<clé>`) et la page (`rights.group.<page>`) se déduisent de la clé.

La fonction `authStore.can(clé)` remplace les comparaisons de profil écrites dans les pages et
composants. Elle ne décide que du profil : les conditions d'état (verrou, statut, saison passée) restent dans la page.

Quand un état change la liste des profils (ex. statut d'une compétition en saison passée), la table porte **deux
entrées**. Quand le seuil vient d'api2 (`eligibility.forceMaxProfile`), l'entrée l'indique en condition et affiche la
valeur par défaut (2).

## 4. Mode droits

- Interrupteur « Afficher les droits » dans le menu utilisateur, visible du seul profil 1 **effectif** : sous un
  mandat d'un autre niveau, ni interrupteur, ni pastille, ni matrice (retour de recette du 2026-12-30 ; ils restaient
  auparavant disponibles pour le profil principal 1).
- Les blocs « Accès à cette page » et « Droits de cette page » reprennent la couleur violette des pastilles, comme
  l'interrupteur « Afficher les droits » quand il est activé (bureau et mobile).
- Désactivé par défaut ; le choix est mémorisé sur l'appareil (`localStorage`).
- Activé : une pastille accompagne chaque élément protégé affiché (entrées de menu, tuiles d'accueil, titres de
  page, boutons, actions en masse, en-têtes de colonne, blocs). Une seule pastille par colonne, pas une par ligne.
- Les actions placées dans un menu déroulant, une fenêtre modale ou une carte mobile ne portent pas de pastille :
  un bloc dépliable en tête de page, « Droits de cette page », les liste toutes.
- Désactivé : aucune différence de rendu avec aujourd'hui.

### 4.1 Libellé des pastilles

Calculé à partir de `profiles`, jamais saisi à la main.

| Profils | Libellé |
|---|---|
| 1 | `1` |
| 1 à 3 | `≤3` |
| 1 à 9 (tous les niveaux jusqu'au dernier, sans trou) | `≤9` |
| tous sauf un (ici 7) | `≠7` |
| 1 à 6 et 8 | `≤8 −7` |
| 1, 2, 5, 10 | `≤2 +5 +10` |
| 1, 2 ou capacité Rédacteur | `≤2 +R` |
| droit conditionnel | suffixe `*` |

### 4.2 Détail

Au survol, au focus clavier ou au toucher : le libellé de l'action, les noms des profils concernés, la condition
éventuelle. La pastille est focalisable, a un `aria-label` équivalent, et n'est jamais imbriquée dans un bouton ou un
lien (la toucher ne déclenche pas l'action).

## 5. Page matrice des droits

- Route `/access-rights`, menu **Administration > Droits > Matrice des droits**.
- Réservée au profil 1 effectif (menu et accès direct par URL), indépendamment du mode droits.
- Lignes : toutes les entrées de la table, groupées par page, dans l'ordre du menu.
- Colonnes : libellé, profils 1 à 10 (✅ ou vide), Rédacteur, condition. En-têtes et première colonne fixes au
  défilement.
- Filtres : recherche sur le libellé ; « profil » (ne montre que les droits d'un niveau).
- Un rappel en tête de page : la matrice décrit l'interface d'app4 ; api2 applique ses propres contrôles et le
  périmètre de chaque utilisateur.
- Textes FR et EN, thèmes clair et sombre.

## 6. Critères d'acceptation

### Table et libellés (Vitest `unit`)

| ID | Critère |
|---|---|
| ADM-RGT-01 | `can(clé)` est vrai si et seulement si le profil effectif est dans `profiles`, ou si l'utilisateur a la `capability` de l'entrée. |
| ADM-RGT-02 | Tout droit, mode droits compris, est évalué sur le profil effectif (mandat actif). |
| ADM-RGT-03 | Le libellé respecte chaque ligne du § 4.1. |
| ADM-RGT-04 | Toute entrée a un libellé et un groupe traduits en FR et EN, et toute condition a sa traduction. |
| ADM-RGT-05 | Aucune comparaison de profil ne subsiste hors de la table (test qui parcourt les sources, avec liste d'exceptions justifiées : règles sur les valeurs). |
| ADM-RGT-06 | Pour chaque entrée, la liste des profils est égale à celle qu'appliquait le code avant migration (table de référence dans le test). |

### Mode droits (Vitest `nuxt`)

| ID | Critère |
|---|---|
| ADM-RGT-10 | L'interrupteur n'apparaît que pour un profil effectif 1. |
| ADM-RGT-11 | Mode désactivé (défaut) : aucune pastille dans le DOM. |
| ADM-RGT-12 | Mode activé : les entrées de menu protégées portent la pastille de leur clé. |
| ADM-RGT-13 | Le choix survit au rechargement ; il est sans effet sous un mandat d'un autre niveau, et pour un autre compte non profil 1 sur le même appareil. |
| ADM-RGT-14 | Le détail s'ouvre au survol, au focus et au toucher ; toucher la pastille ne déclenche pas l'action voisine. |

### Matrice (Vitest `nuxt`)

| ID | Critère |
|---|---|
| ADM-RGT-20 | Un profil effectif autre que 1 est redirigé vers l'accueil et ne voit pas l'entrée de menu. |
| ADM-RGT-21 | La page affiche une ligne par entrée de la table. |
| ADM-RGT-22 | Le filtre « profil 7 » ne garde que les entrées dont la liste contient 7. |
| ADM-RGT-23 | La recherche filtre sur le libellé traduit, sans tenir compte de la casse ni des accents. |

## 7. Découpage

| Lot | Contenu | Livrable utile seul |
|---|---|---|
| 1 | Table pour les menus, tuiles et accès aux pages ; libellés ; mode droits sur ces éléments ; page matrice | oui |
| 2 | Compétitions, Documents, Équipes, Journées, Matchs, Classements, Statistiques : actions dans la table et pastilles | oui |
| 3 | Présence, Scoring, Scrutineering, pages d'administration et éditorial | oui |

Les trois lots sont livrés ensemble ; la matrice est complète.

L'inventaire des droits est la table elle-même (`sources/app4/utils/permissions.ts`), lisible dans la page matrice.

## 8. Écarts entre documentation et code, arbitrés le 2026-12-28

| # | Sujet | Décision | Fait |
|---|---|---|---|
| E1 | Profil 9 : consultation Compétitions, Équipes, Documents, Clubs | le code a raison (menus masqués) | DROITS_PAR_PROFIL corrigé |
| E2 | Verrouiller un match : ≤4 (PAGE_MATCHS) ou ≤6 (code) | le code a raison | PAGE_MATCHS corrigé |
| E3 | Classements : changer le type / le statut | le code a raison (type ≤2 ; statut ≤3, ≤2 en saison passée) | DROITS_PAR_PROFIL corrigé |
| E4 | Page Événements : boutons ≤3, sans redirection | la documentation a raison (page ≤2) | redirection ajoutée ; `/events/{id}/gamedays` reste ≤3, avec redirection au-delà |
| E5 | Profil 1 sous mandat : suppressions, structure du site | lire le mandat, comme api2 | app4 corrigé |

## 9. Questions tranchées

| # | Question | Décision |
|---|---|---|
| Q-1 | Devenir du tableau manuel DROITS_PAR_PROFIL.md ? | Le garder. |
| Q-2 | Quand arbitrer E1 à E5 ? | Arbitrés le 2026-12-28 (§ 8). |
| Q-3 | Vérifier la concordance de tout l'existant avec api2 ? | Chantier distinct, plus tard. |

## 10. Écarts découverts à l'implémentation, arbitrés le 2026-12-29

| # | Constat | Décision | Fait |
|---|---|---|---|
| D1 | Supprimer une compétition : app4 ≤2, api2 profil 1 seul | profils 1 et 2 | api2 passe à `ROLE_ADMIN` (unitaire et en masse) |
| D2 | Retirer une équipe d'une phase : app4 ≤6, api2 ≤4 | profils 1 à 4 | droit `rankings.removePhaseTeam` dans app4 |
| D3 | Association journées ↔ événement (≤3) sans entrée pour le profil 3 | profils 1 et 2 | `events.associate` ≤2, api2 passe à `ROLE_ADMIN` |
| D4 | Feuille de présence d'équipe et profil 9 : app4 l'affiche, api2 la refuse, PAGE_PRESENCE § 1.2 l'exclut | l'API ne sert au profil 9 qu'à recharger les compositions de match ; pas d'interface | `presence.view` remplacé par `presence.teamView` (≤8, 10) et `presence.matchView` (≤9) ; api2 inchangé, les routes de match suffisent |
| D5 | Journées, Classements (publié), Statistiques et profil 9 | profils jusqu'à 8 | DROITS_PAR_PROFIL corrigé (menus déjà masqués) |
