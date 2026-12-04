# Fixtures de test — api2

Jeu de données **minimal** et **synthétique** pour la suite `integration` d'api2
(Phase 4 du plan CI/CD).

## Ce que ce n'est pas

Ce n'est **pas** un extrait de la base réelle : aucune donnée de production,
aucun nom de licencié, aucun club existant. Tout est inventé (saisons `2999`/
`2998`, compétitions `TST*`, événements à partir de l'`Id` 9000). C'est
volontaire :

- pas de données personnelles dans le repo (RGPD),
- des jeux stables : un test ne casse pas parce qu'un vrai match a été saisi,
- lisible : on voit d'un coup d'œil quel cas chaque ligne couvre.

## Fichiers

| Fichier | Rôle |
|---|---|
| `schema.sql` | `CREATE TABLE` des seules tables utilisées par les tests |
| `data.sql` | Les lignes de test (chaque ligne commentée avec le cas couvert) |

Le schéma est un **sous-ensemble** de la vraie base, copié depuis `SHOW CREATE
TABLE`, sans les clés étrangères vers les tables non incluses (sinon il faudrait
recopier la moitié du schéma). Les types et les valeurs par défaut sont
identiques à la production — c'est ce qui compte pour que le SQL des contrôleurs
se comporte pareil (`char(1)`, `char(4)` pour les saisons, `Publication` à `''`
par défaut, etc.).

## Utilisation

En CI, le job `tests-api2` crée un service MariaDB, charge ces deux fichiers,
puis lance `composer test-integration`. En local, tout passe par le Makefile —
la base de test `kpi_fixtures_test` est (re)créée et rechargée automatiquement :

```bash
make api2_test_fixtures       # (re)charge schema.sql puis data.sql
make api2_test_integration    # recharge les fixtures, puis joue la suite integration
```

Inutile de taper les `docker exec` à la main : les cibles gèrent la création de la
base, le chargement des deux fichiers et le `DATABASE_URL` de la suite.

⚠️ **Ne jamais pointer la suite `integration` sur la base de dev/préprod/prod** :
les tests supposent ces fixtures et n'ont aucune raison d'y trouver leurs ids.
Ils ne font que des `SELECT` aujourd'hui, mais la garde reste la règle.

## Jeu « résultats publics » (groupe `TSTRES`)

Consommé par les tests de caractérisation (`tests/Integration/PublicResultsCharacterizationTest.php`) et les
endpoints du site public ([API_PUBLIC_RESULTS.md](../../DOC/specs/public/API_PUBLIC_RESULTS.md)) :

| Élément | Cas couverts |
|---|---|
| `RCH` (CHPT, `ON`) | journées publiées / non publiée / `Pause`, matchs terminés, en cours, à venir, non publié, buteurs |
| `RCP` (CP, `END`, tour final) | poule classée, poule sans classement (équipes déduites des matchs), finale, placeholders `[V11-P12]`, médailles |
| `RMU` (MULTI, `END`, tour final) | classement sans match |
| `RAT` (CHPT, `ATT`) / `RNP` (non publiée) | filtres de statut et de publication |
| Événement `77` (publié) / `78` (non publié) | ids < 3000 = tournoi `kp_evenement` ; journées liées par `kp_evenement_journee` |

## Jeu « site public, phase 3 » (transverse)

Consommé par `tests/Integration/PublicSiteEndpointsTest.php`
([API_PUBLIC_TRANSVERSE.md](../../DOC/specs/public/API_PUBLIC_TRANSVERSE.md)) :

| Élément | Cas couverts |
|---|---|
| `kp_equipe` 101–131 | équipes engagées ci-dessus ; 105 « Alpha Deux » : deuxième équipe du club C001 |
| `kp_club` C001–C012, C099 | position valide / absente / illisible, nom à tiret (« Saint-Malo »), club **sans équipe** (C099, jamais publié) |
| `kp_cd` / `kp_cr` | comités départementaux et régional de la fiche club |
| `RCP` 2998 (CP, `END`, finale) / `RQL` 2998 (CHPT `END`, tour 1) | historique sur deux saisons ; palmarès d'équipe avec et sans médaille |
| Joueurs 9505 (`E`) et 9506 (`X`) de l'équipe 9301 | composition : entraîneur après les joueurs, joueur `X` exclu |

Les fichiers de référence JSON sont dans `sources/api2/tests/Integration/__snapshots__/` ; un changement voulu
se régénère avec `UPDATE_SNAPSHOTS=1` et se relit dans le diff.

## Jeu « scoring » (refonte live, lots 1 à 4)

Ces lignes servent `ScoringPublicEndpointsTest`, qui vérifie le **contrôle d'accès** du
chemin de lecture public des incrustations. Elles réutilisent l'événement `77` (publié) et
l'événement `78` (non publié) du jeu « résultats publics » ci-dessous : un seul jeu d'ids,
pas de tournoi dédié au scoring.

| Ligne | Cas couvert |
|---|---|
| `tsttok-valid-event-77` | jeton valide, portée événement → accès accordé sur tous les terrains de `77` |
| `tsttok-valid-pitch1` | valide mais restreint au terrain `1` → refusé sur un autre terrain |
| `tsttok-expired` | expiré → refusé |
| `tsttok-revoked` | révoqué (expiration lointaine : c'est bien la révocation qui tranche) |
| `tsttok-other-event` | valide pour l'événement `78` → n'ouvre rien sur `77` |

Les tables `scoring_display_settings` et `scoring_live_state` sont créées mais **vides** :
les tests d'accès doivent échouer **avant** toute lecture de données de match, le programme
doit savoir répondre avec les seuls réglages par défaut, et `/scoring/state/{id}` doit
renvoyer un 404 explicite sur un match sans état live.


## Ajouter un cas

1. Ajouter la ligne dans `data.sql` **avec un commentaire** disant quel test la
   consomme.
2. Si une nouvelle table est nécessaire, copier son `SHOW CREATE TABLE` dans
   `schema.sql` (en retirant les FK vers des tables absentes).
3. Ne jamais réutiliser un id existant : les tests asserted sur des ids précis.

## Jeu « scrutineering et profil 10 » (saison `2997`)

Consommé par `tests/Integration/StaffScrutineeringTest.php`, `PresenceScrutineerTest.php` et
`ScrutineerProfileAssignmentTest.php` ([PAGE_SCRUTINEERING.md](../../DOC/specs/PAGE_SCRUTINEERING.md)) :

| Élément | Cas couverts |
|---|---|
| Événement `80` (non publié, hors app2) | journées 9271 (`SCA`) et 9272 (`SCB`) |
| `SCA` (non verrouillée) | 9381 Scrut Alpha (C001), 9382 Scrut Bravo (C002), 9383 Germany Men (`GER`) |
| `SCB` (verrouillée) | 9384 Scrut Alpha Deux (C001, même équipe de club que 9381 : copie), 9385 Germany Women (`GER-W`) |
| `SCC` (hors événement) | journée 9273 rattachée à aucun événement ; 9386 Scrut Charlie (C001), joueur 9517 |
| `kp_scrutineering` | 9381 : un joueur complet et un partiel → « partiel » ; 9382 : ligne remise à 0 → « non contrôlé » |
| Comptes | `TSCRUT` (profil 10, SCA + SCB + SCC, limité à l'événement 80 donc sans SCC, club C002 ignoré), `TSCRUTA` (profil 10, SCA + SCC, sans limite d'événement), `TDIV` (profil 3), `TCLUB` (profil 7, club C002), `TCLUBA` (profil 7, club C001, SCA + SCB : copie de composition) |

`kp_licence` reprend la définition de production (colonnes lues par la feuille de présence), avec `kp_arbitre`,
`kp_surclassement` et `kp_categorie` (vides).

## Jeu « documents PDF »

Consommé par `tests/Integration/PdfEndpointsTest.php` ([PDF_GOTENBERG.md](../../DOC/specs/PDF_GOTENBERG.md)), en plus des
comptes du jeu scrutineering (`TADMIN`, `TVIEW`, `TDIV`, `TCLUB`, `TSCRUT`) et des compétitions `SCA`/`SCC` (2997) et `RCH`/`RNP` (2999) :

| Élément | Cas couverts |
|---|---|
| `TSCORE` (profil 9) | feuille de marque permise, équipes engagées refusées (`ROLE_SCORER` sans `ROLE_VIEWER`) |
| Mandat `9701` de `TDIV` (profil 3, `SCC`) | périmètre du mandat actif : `SCC` permis, `SCA` refusé (PDF-AUTH-03) |

## Jeu « changer un code compétition » (RSF-03)

Consommé par `tests/Integration/AdminChangeCompetitionCodeTest.php`
([REALIGNEMENT_STRUCTURES_FFCK.md](../../DOC/developer/archive/features/REALIGNEMENT_STRUCTURES_FFCK.md)), qui renomme
`TSTRN` en `TSTRX` (ou `TSTFAIL`). Chaque référence existe en `2999` (saison active) et en `2998` (passée), pour
distinguer le mode « toutes saisons » du mode « saison active ».

| Élément | Cas couverts |
|---|---|
| `TSUPER` (profil 1) | appelant de l'opération (super administrateur) |
| `TSTRN` (2999, 2998) | code renommé ; son `Code_ref` est son propre code |
| `TSTRB` (2999, 2998) | `Code_ref` = `TSTRN` : suit le renommage du code de référence |
| `TSTMU` (2999, 2998) | multi-compétition `["TSTRN","TSTRB"]` |
| Groupe `TSTRN` (`kp_groupe`) | cible de la clé étrangère de `Code_ref` : renommé (toutes saisons) ou copié sous le nouveau code (saison active) |
| `kp_rc` `9801` (2999), `9802` (2998) | responsables de compétition |
| Mandats `9801` (2999), `9802` (2998) de `TDIV` | filtre `\|TSTRN\|TSTRB\|` |
| `TRSFA` (2999), `TRSFP` (2998) | filtres utilisateur complets (liste `\|…\|` et liste SQL) |
| `TRSFS` (2999) | filtre utilisateur dont seule la liste SQL porte le code |
| `kp_form` `9801` (2999), `9802` (2998) | formulaires d'inscription liés à la compétition |

**Échec provoqué (test d'atomicité)** : `schema.sql` ajoute à `kp_user_mandat` la contrainte
`chk_fixture_rename_failure` (absente de la prod), qui refuse un filtre contenant `|TSTFAIL|`. Renommer en
`TSTFAIL` échoue donc au **dernier** UPDATE du renommage (filtres de mandat), une fois toutes les autres références
écrites : le test vérifie que rien n'est resté à moitié renommé et que `FOREIGN_KEY_CHECKS` est rétabli. Une
contrainte de base de données reste le moyen le plus simple de faire échouer une requête réelle au milieu du
renommage sans doubler la connexion ni exposer une étape interne du service ; si l'ordre des UPDATE change,
garder les filtres de mandat en dernier.

## Fichier PCE de fixture (import PCE)

Consommé par `tests/Integration/ImportPceTest.php` ([REALIGNEMENT_STRUCTURES_FFCK.md](../../DOC/developer/archive/features/REALIGNEMENT_STRUCTURES_FFCK.md)),
qui lance `app:import-pce --file=…`. Le fichier n'est pas dans ce dossier mais dans
`sources/api2/tests/Fixtures/pce/pce-2999.txt` (seul `sources/` est monté dans le conteneur api2).

| Élément | Cas couverts |
|---|---|
| `[date_valeur]` `2999-01-15` | saison du fichier résolue sur `kp_saison` → `2999` |
| Licenciés `8801`–`8804` | CR `CRP1`/`CRP2`, CD `CD033`→`3300` et `CD064`→`6400`, Clubs `033001`→`3301`, `033002`→`3302`, `064001`→`6401` |

Aucune de ces structures n'existe dans `data.sql` : l'import les crée. Pour un cas de mise à jour, insérer la
structure dans `data.sql` avec un libellé ou un rattachement différent de celui du fichier.

## Jeu « copie de composition de match »

Consommé par `tests/Integration/PresenceMatchCopyTest.php` ([PAGE_PRESENCE.md](../../DOC/specs/PAGE_PRESENCE.md) § 1.2,
mode match) : la copie vers les matchs de la journée est ouverte aux profils ≤ 6, vers la compétition aux profils ≤ 4 ;
la feuille de match est éditée par les profils ≤ 7 et 9 ; on n'y ajoute qu'un joueur de la feuille de présence.

| Élément | Cas couverts |
|---|---|
| `PCM` (2997, non publiée) | journées 9275 (J1) et 9276 (J2) ; équipes 9395 (C001, sans composition) et 9396 (C002) |
| Feuille de présence de 9396 | 9513 (E), 9516 (C) et 9518 (-) ajoutables à un match ; 9514 (A), 9517 (X) non ajoutables |
| Matchs 9471 (J1), 9472 (J1), 9473 (J2), 9474 (J2) | 9471 = source (9395 en A : 9511, 9512) ; 9395 est B dans 9472 ; seul 9474 est validé |
| `TCOMP` (4), `TORGA` (6), `TTEAMP` (7), `TVIEWP` (8), `TSCOREP` (9) | les deux copies / la copie journée seule / aucune copie / lecture seule / feuille de match sans copie |

## Contrôleurs d'administration (ticket test-coverage 05)

Les tests `tests/Integration/Admin*Test.php` du ticket réutilisent les comptes `T*` et les données ci-dessus, sans
ligne dédiée. Deux ajustements du schéma les servent :

| Élément | Pourquoi |
|---|---|
| `kp_match.Id` en `AUTO_INCREMENT` | comme en production (`SQL/kpi_structure.sql`) : la copie de compétition insère des matchs sans `Id` |
| Tables `kp_tv` et `kp_tv_label` (vides) | pupitre TV (`AdminTvTest`) : voies, libellés et scénarios |
