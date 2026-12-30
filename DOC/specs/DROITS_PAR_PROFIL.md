# App4 — Matrice des droits par profil

> Ce que montre l'interface est décidé par la table `sources/app4/utils/permissions.ts`, consultable dans app4
> (**Administration > Droits > Matrice des droits**, profil 1 —
> [spec](FEATURE_ACCESS_RIGHTS_DISPLAY.md)). Ce document ajoute les règles d'api2 et de périmètre.

## Profils utilisateurs

| Niveau | Nom |
|--------|-----|
| **1** | Super Admin |
| **2** | Bureau CNAKP |
| **3** | Responsable de compétition |
| **4** | Responsable de poule |
| **5** | Délégué fédéral |
| **6** | Organisateur journée |
| **7** | Resp. club/équipe |
| **8** | Consultation simple |
| **9** | Table de marque |
| **10** | Contrôle équipement (scrutineering) — profil spécialisé, hors hiérarchie, voir [PAGE_SCRUTINEERING.md](PAGE_SCRUTINEERING.md) |

---

## Légende

- **C** = Consultation
- **M** = Création / Modification
- **S** = Suppression
- ✅ = autorisé | ❌ = interdit | — = non applicable

---

## Tableau des droits

| Page / Fonctionnalité | Action | 1 | 2 | 3 | 4 | 5 | 6 | 7 | 8 | 9 | 10 |
|---|---|---|---|---|---|---|---|---|---|---|---|
| **Compétitions** | C | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| | M créer | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | M modifier | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Images : choisir une image existante | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Images : upload ou import depuis une URL (sinon demande par e-mail à contact@kayak-polo.info) | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Publier/dépublier | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Verrouiller | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | S (supprimer) | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Copier une compétition | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Modifier le code (importé) | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Équipes** | C | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ✅ |
| | C — colonnes Poule/Tirage masquées si compétition ATT | — | — | — | — | — | — | ✅ | — | — | — |
| | M (modifier inline) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| | Formulaire couleurs / logo | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Opérations spéciales (copie compo…) | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Journées** | C | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| | C — journées publiées uniquement | — | — | — | — | — | — | ✅ | — | — | — |
| | C — compétitions en attente (ATT) masquées | — | — | — | — | — | — | ✅ | — | — | — |
| | M (créer/modifier journée) | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Sélection journée (filtre) | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Associer événements | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Modifier code/niveau (champ restreint) | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Matchs** | C | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ |
| | C — matchs publiés uniquement | — | — | — | — | — | — | ✅ | — | — | — |
| | C — journées non publiées masquées | — | — | — | — | — | — | ✅ | — | — | — |
| | C — compétitions en attente (ATT) masquées | — | — | — | — | — | — | ✅ | — | — | — |
| | Voir colonne Publié | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ✅ | ✅ | ❌ |
| | Voir colonne Imprimé | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ✅ | ✅ | ❌ |
| | M (modifier match/horaire) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| | Saisir scores | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ✅ | ❌ |
| | Verrouiller scores | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| | Feuille de marque (standard) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| | Feuille de marque (avancée) | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Classements** | C (classement calculé) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| | C (classement publié) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| | Calculer classement | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| | M (modifier inline) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| | Publier classement | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| | Dépublier classement | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Consolider classement | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| | Retirer une équipe sans match d'une phase | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Transférer classement | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Changer le type | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Changer le statut (saison passée : profils 1–2) | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Classements initiaux (C) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| **Statistiques** | C (types standard) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| | C (types restreints) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| **Athlètes** | C | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| | M (modifier données) | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Surclassements : liste et exports ([page](PAGE_SURCLASSEMENTS.md)) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| | Surclassements : créer / changer l'état / supprimer une ligne KPI | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Surclassements : administrer la liste des catégories | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Surclassements : modifier / supprimer une ligne PCE (alerte d'écrasement) | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Feuille de présence (équipe)** | C | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ✅ |
| | M/S (si non verrouillée) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ✅ |
| | Copier depuis autre compétition | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ✅ |
| | Créer un joueur | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ✅ |
| | Rechercher par licence | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ✅ |
| **Feuille de présence (match)** | C | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ |
| | M/S (si non validé ; ajout limité aux joueurs de la feuille de présence) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ✅ | ❌ |
| | Copier vers matchs de la journée | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| | Copier vers compétition | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Scrutineering** (contrôle équipement, depuis la page Équipes) | C/M, réinitialiser une équipe | ✅ | ✅ | ❌ | ❌ | ✅ | ❌ | ❌ | ❌ | ❌ | ✅ |
| | Vue d'ensemble de l'événement | ✅ | ✅ | ❌ | ❌ | ✅ | ❌ | ❌ | ❌ | ❌ | ✅ |
| **Documents** | C (accès à la page) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ✅ | ❌ | ❌ |
| | C (section Contrôle) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| | C (section Événement) | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Clubs** | C | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| | M/S | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Utilisateurs** | C (accessible) | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | M (créer/modifier) | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | S (supprimer) | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Gérer les mandats | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Attribuer le profil 10 (utilisateur ou mandat) | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Désignations** ([FEATURE_DESIGNATIONS.md](FEATURE_DESIGNATIONS.md)) | C (suivi : matrice de couverture) | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | C (récapitulatif, relevé des faits) | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | M (désigner, retirer) | ✅ | ✅ | ✅ sauf RC et bureau CNA (DES-06) | ❌ | ✅ délégué CNA du périmètre seulement : représentant des compétiteurs et jury d'appel (pas le juge arbitre, profil 5 aussi) | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Désigner un RC : génère un mandat de **profil 3** (Responsable de compétition, D8) | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Compétitions affichées (matrice, filtres Sections et Compétitions) : celles du contexte de travail actif seulement (SUI-09) | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Corriger le club figé, copier les RC d'une saison | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Lire les Désignations d'un périmètre (bloc Désignations) | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Mandat généré : RC → 3 ; représentant CNA et juge arbitre → 5 (un seul mandat par saison et par profil, MAN-14) ; R1 → 6 ; responsable d'équipe → 7 ; resp. contrôle matériel → 10 (Contrôle équipement) ; resp. tables de marque, arbitres non-joueurs, jury → aucun | — | — | — | — | — | — | — | — | — | — |
| **Groupes** | C/M/S | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Événements** | C/M/S | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Journal** | C | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **TV (configuration scoreboard)** | C/M | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Opérations** | (saisonnières/import-export) | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Utilisateurs — capacité Rédacteur** | Attribuer / retirer | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Classement national des clubs** ([spec](PAGE_CLASSEMENT_NATIONAL_CLUBS.md)) | C/M/Calculer/Valider/Publier | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |

### Documents PDF ([PDF_GOTENBERG.md §7](PDF_GOTENBERG.md))

Contrôlés par api2 (`/admin/pdf/*`), dans le périmètre du mandat actif. Les PDF publics (`/pdf/*` : classements
publiés, listes et grilles de matchs publiés, QR codes) sont accessibles sans authentification.

| Document PDF | 1 | 2 | 3 | 4 | 5 | 6 | 7 | 8 | 9 | 10 |
|---|---|---|---|---|---|---|---|---|---|---|
| Équipes engagées, feuille jury (instances) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| Feuille de présence (FR/EN, photos, par catégorie) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ ¹ | ✅ | ❌ | ✅ ² |
| Feuille de présence U21, feuille visa | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| Feuille de présence avec dates de naissance | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| Feuille de contrôle (scrutineering) | ✅ | ✅ | ❌ | ❌ | ✅ | ❌ | ❌ | ❌ | ❌ | ✅ ² |
| Pool arbitres | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| Liste des matchs (admin) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ ³ | ✅ | ✅ | ❌ |
| Feuille de marque PDF | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ ³ | ✅ | ✅ | ❌ |
| Classements calculés (provisoires), justification de départage | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| Statistiques (types standard) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| Statistiques (types restreints), cartons cumulés | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| Classement national des clubs (public top N, document de travail) | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| Règles métier (valeurs des catalogues, [FEATURE_RULES_CATALOG_PDF.md](FEATURE_RULES_CATALOG_PDF.md)) | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |

¹ équipes de ses clubs uniquement. ² toutes les équipes de ses compétitions. ³ matchs et journées publiés uniquement.

### Éditorial (site public — [PAGE_CMS.md](PAGE_CMS.md))

Droits **indépendants du niveau** : la capacité **Rédacteur** (`editor`, table `kp_user_capability`) s'ajoute au
profil d'un utilisateur, quel que soit son niveau. Les profils 1–2 ont les droits du Rédacteur sans la capacité.

| Fonctionnalité | Rédacteur | Profil 2 | Profil 1 | Autres |
|---|---|---|---|---|
| Articles, pages, médiathèque, albums : consulter, créer, modifier | ✅ | ✅ | ✅ | ❌ |
| Albums : renommer, rendre public | ✅ | ✅ | ✅ | ❌ |
| Albums : inclure dans la photo du jour | ✅ | ✅ | ❌ | ❌ |
| Publier / dépublier / programmer | ✅ | ✅ | ✅ | ❌ |
| Archiver (corbeille) | ✅ | ✅ | ✅ | ❌ |
| Formulaires : créer, modifier, inscriptions, export | ✅ | ✅ | ✅ | ❌ |
| Supprimer définitivement | ❌ | ✅ | ✅ | ❌ |
| Attribuer la capacité Rédacteur (fiche utilisateur) | ❌ | ✅ | ✅ | ❌ |
| Menu « Le kayak-polo », blocs d'accueil, redirections | ❌ | ❌ | ✅ | ❌ |
| Catégories des actualités (ajout, libellés, ordre, suppression) | ❌ | ❌ | ✅ | ❌ |

Depuis le 06/12/2026, la **structure du site public** (menu, accueil, redirections, catégories) est réservée au
profil 1 (api2 `ROLE_SUPER_ADMIN`, app4 `isSuperAdmin`).

---

## Notes importantes

- Les droits s'appliquent dans le **périmètre filtré** de l'utilisateur (saisons, compétitions, clubs) — un profil 6 ne voit/modifie que les journées qui lui sont assignées.
- Le système de **mandats** permet d'élever ou restreindre temporairement le profil effectif.
- Les actions M/S sont bloquées si la ressource est **verrouillée**, indépendamment du profil.
- Le profil **9 (Table de marque)** a un accès très ciblé : saisie des scores et feuilles de présence match (composition du match, sans copie vers d'autres matchs ; ajout limité aux joueurs de la feuille de présence de l'équipe). Il n'a pas accès à la feuille de présence équipe.
- Le profil **10 (Contrôle équipement)** est hors hiérarchie : aucune consultation générale hormis la page Équipes (lecture seule, son entrée vers le scrutineering), mais scrutineering et feuilles de présence équipe de **toutes** les équipes de ses compétitions (`Limit_clubs` ignoré). Il ne se connecte pas au back-office legacy. Voir [PAGE_SCRUTINEERING.md](PAGE_SCRUTINEERING.md) § 2.
- **Bypass périmètre profils 1 et 2** (voir section suivante) : les filtres de périmètre sont ignorés pour les utilisateurs dont le niveau effectif est ≤ 2.

---

## Bypass périmètre pour profils 1 et 2

### Règle

Pour un utilisateur dont le **niveau effectif** est ≤ 2, tous les filtres de périmètre stockés en base sont **ignorés** :

- `Filtre_saison` (saisons autorisées)
- `Filtre_competition` (compétitions autorisées)
- `Id_Evenement` (événements autorisés)
- `Filtre_journee` (journées autorisées)
- `Limit_clubs` (clubs autorisés)

Ces utilisateurs voient et manipulent **tous** les événements, compétitions, saisons, journées et clubs du système, indépendamment des filtres renseignés sur leur profil.

### Niveau effectif vs niveau de base

Le bypass s'applique au **niveau effectif**, c'est-à-dire :

- Si l'utilisateur a un **mandat actif**, le niveau du mandat (`mandateNiveau`) s'applique.
- Sinon, le niveau de base (`niveau`) s'applique.

**Conséquence concrète** :

| Situation | Niveau de base | Mandat actif | Niveau effectif | Bypass appliqué ? |
|-----------|---------------|--------------|----------------|-------------------|
| Super Admin sans mandat | 1 | — | 1 | ✅ Oui |
| Super Admin avec mandat profil 5 | 1 | niveau 5 | 5 | ❌ Non — filtres du mandat appliqués |
| Bureau CNAKP sans mandat | 2 | — | 2 | ✅ Oui |
| Responsable de compétition avec mandat profil 2 | 3 | niveau 2 | 2 | ✅ Oui — filtres du mandat ignorés |
| Responsable de compétition sans mandat | 3 | — | 3 | ❌ Non — filtres de base appliqués |

Cette logique permet à un super-admin de « simuler » temporairement un profil inférieur (pour tester les droits, aider un utilisateur, etc.) en endossant un mandat.

### Pourquoi ce bypass ?

Les profils 1 et 2 sont des rôles d'administration système qui peuvent avoir des filtres de périmètre renseignés en base (par exemple hérités d'une création historique ou d'une migration). Ces filtres n'ont pas vocation à restreindre leur vision : ces profils doivent pouvoir intervenir sur n'importe quelle compétition/événement/journée en cas de besoin (correction de données, support utilisateur, administration).

### Implémentation technique

Le bypass est centralisé dans l'entité `User` (`sources/api2/src/Entity/User.php`), dans les 5 méthodes d'accès aux filtres :

- `getAllowedSeasons(): ?array`
- `getAllowedCompetitions(): ?array`
- `getAllowedEvents(): ?array`
- `getAllowedJournees(): ?array`
- `getAllowedClubs(): ?array`

Chacune retourne `null` (= aucune restriction) lorsque `getEffectiveNiveau() <= 2`. Tous les contrôleurs API qui consomment ces méthodes héritent automatiquement du bypass, sans modification supplémentaire.

```php
// Exemple pour getAllowedSeasons
public function getAllowedSeasons(): ?array
{
    if ($this->getEffectiveNiveau() <= 2) {
        return null;  // bypass : aucune restriction
    }
    // ... logique existante (base ou mandat)
}
```

### Impact côté frontend

- **WorkContextSelector** : toutes les saisons, compétitions et événements sont listés pour les profils 1/2.
- **UserEditModal** : quand un admin profil 1/2 édite un utilisateur, les listes de compétitions/événements/saisons disponibles dans le formulaire sont **complètes**.
- **Pages filtrées par événement** (ex. `/events/{id}/gamedays`) : les profils 1/2 peuvent associer n'importe quelle journée, même hors de leur périmètre de base.

Aucun changement n'est requis côté frontend : le bypass backend est transparent car les endpoints `/admin/filters/*` renvoient déjà les listes complètes pour ces profils.
