# Relais KPI du calendrier de l'avent du règlement 2027-2030

Trois relais des comptes KPI (page Facebook **kayak-polo.info**) aux posts de la page de la discipline
([TEXTES.md](../TEXTES.md), cases 3, 15 et 17). Règle du [plan § 4](../../../developer/in-progress/PLAN_COMMUNICATION_SAISON_2027.md) :
la discipline **publie d'abord** la règle, KPI **relaie dans les 48 h** avec la partie outil.

**Statut** : 📝 proposition à valider (mise à jour du 1er décembre 2026 après les précisions du propriétaire).

| # | Relais | Publié | Post de la discipline à partager | État dans KPI |
|---|---|---|---|---|
| 1 | « Objectif zéro papier » | **sam. 5 déc.** | case 3, jeu. 3 déc. | Feuille de présence et console de scoring : **en production** |
| 2 | « Le carton noir est dans KPI » | **jeu. 17 déc.** | case 15, mar. 15 déc. | **En production avant le 15 déc.** (à vérifier le 17 au matin) |
| 3 | « 60 ou 40 ? » | **sam. 19 déc.** | case 17, jeu. 17 déc. | **En production** avec la console de scoring |

Pause KPI du 21 déc. au 3 janv. : aucun relais après le 19 décembre.

## État de KPI (précisions du propriétaire, 1er décembre 2026)

- **admin2** est déjà en production : le lien « Administration », y compris depuis le site public legacy, renvoie vers
  `admin2`. Aucune communication n'a encore été faite dessus : les relais 1 à 3 en sont la **première annonce**.
- La **feuille de présence** est fonctionnelle en production.
- La **console de scoring** l'est aussi, pour tous les profils qui ont un match à saisir.
- Le **chrono de tir 60 / 40** est déjà disponible dans la console de scoring.
- Le **carton noir** sera en production avant le 15 décembre.

Conséquence : plus de « arrive dans KPI », sauf repli pour le carton noir (voir plus bas). Les visuels sont des
**illustrations dessinées** (étiquette « Illustration »), pas des captures : aucune capture de la console n'a été
faite, et il n'en faut pas pour publier. Si l'on en veut, les faire sur données publiques ou de démonstration, sans
nom de joueur ni d'arbitre.

**Vérification la veille de chaque publication** : ouvrir la console de scoring en production et contrôler que la
fonction relayée y est bien (carton noir : le 16 au soir ; chrono 60 / 40 : le 18 au soir).

**Repli pour le carton noir** si, le 16 décembre, il n'est pas en production : dans le texte du relais 2, remplacer
« est dans KPI » par « arrive dans KPI » et retirer la phrase « Il est disponible… » ; dans `visuels.html` (`#r2`),
remplacer le titre par « arrive dans KPI » et la pastille par « 🛠 À venir dans KPI » ; sans date.

## Règles communes

- Charte **KPI** (fond sombre, bleus et rouges FFCK, Raleway), distincte de celle de l'avent (papier clair, orange CNA).
- Vocabulaire grand public : « console de scoring », « feuille de présence », « admin2 ».
  Jamais app2 / app3 / app4, jamais « gymnase ».
- **Aucune médaille de match**, ni dans les textes ni dans les visuels ; aucun nom de joueur, d'arbitre ou de club.
- Le règlement et ses annexes sont en cours de finalisation : on reste au niveau du principe, sans numéro d'article,
  sans durée de suspension.
- Lien marqué : `?mtm_campaign=saison2027&mtm_source=facebook&mtm_content=<sujet>`. Les trois relais pointent sur
  `https://www.kayak-polo.info/admin2` : c'est là que les profils concernés se connectent.
- Publier d'abord le **partage** du post de la discipline (bouton « Partager », avec le texte du relais), puis déposer
  le commentaire s'il y en a un (§ Commentaires).

---

## Relais 1 — samedi 5 décembre : « Objectif zéro papier »

**Partage de** : la case n° 3 de la discipline (jeudi 3 décembre).
**Visuel** : `relais-kpi-1-zero-papier.png` (1080×1350). Pastille « Disponible dans admin2 ».

**Texte**

> 📱 Zéro papier, côté KPI : c'est déjà possible.
>
> ✅ Feuille de présence : le responsable d'équipe ou de club la remplit en ligne, depuis son téléphone, avant la
> journée, et peut copier une compo d'une compétition à l'autre.
> ✅ Console de scoring : la table saisit le match directement en ligne (score, chrono, cartons), sans feuille papier.
>
> Rendez-vous dans l'administration (admin2) avec votre compte :
> 👉 https://www.kayak-polo.info/admin2?mtm_campaign=saison2027&mtm_source=facebook&mtm_content=avent-zero-papier
>
> Le règlement 2027-2030 ouvre la porte à une organisation dématérialisée : l'outil est prêt, la mise en place se fait
> progressivement à partir de 2027.
> #Règlement2027 #KayakPolo #KPIsaison2027

## Relais 2 — jeudi 17 décembre : « Le carton noir est dans KPI »

**Partage de** : la case n° 15 de la discipline (mardi 15 décembre).
**Visuel** : `relais-kpi-2-carton-noir.png` (1080×1350). Pastille « Nouveau dans la console de scoring ».

**Texte**

> ⬛ Le carton noir est dans KPI.
>
> Il remplace le « carton rouge définitif » dans le règlement 2027-2030 : exclusion définitive du joueur, sans
> remplacement, avec une suspension.
>
> Il est disponible dans la console de scoring : la table le saisit comme les autres cartons, et il apparaît ensuite
> dans la feuille de match et la frise du match.
> 👉 https://www.kayak-polo.info/admin2?mtm_campaign=saison2027&mtm_source=facebook&mtm_content=avent-carton-noir
>
> Le règlement et ses annexes sont en cours de finalisation.
> #Règlement2027 #KayakPolo #KPIsaison2027

> ⚠️ « apparaît ensuite dans la feuille de match et la frise » : à confirmer le 16 au soir en regardant un match de
> test, sinon retirer cette phrase.

## Relais 3 — samedi 19 décembre : « 60 ou 40 ? »

**Partage de** : la case n° 17 de la discipline (jeudi 17 décembre).
**Visuel** : `relais-kpi-3-chrono-60-40.png` (1080×1350). Pastille « Déjà dans la console de scoring ».

**Texte**

> ⏱️ 60 ou 40 ? Le chrono de tir est déjà dans la console de scoring.
>
> Avec le règlement 2027-2030, le chrono se relance à 60 secondes après une prise de possession, ou à 40 secondes
> après un rebond offensif. À la table, un bouton « 60 s », un bouton « 40 s » et un bouton d'arrêt : le chrono suit
> le jeu, sans calcul.
> 👉 https://www.kayak-polo.info/admin2?mtm_campaign=saison2027&mtm_source=facebook&mtm_content=avent-chrono-60-40
>
> Le règlement et ses annexes sont en cours de finalisation. Chez les jeunes : 60 s seulement en U18, pas de chrono
> de tir en U15.
> #Règlement2027 #KayakPolo #KPIsaison2027

> ⚠️ La phrase sur les jeunes reprend la case 17 de la discipline : vérifier que la console n'applique pas déjà
> une règle différente avant de la garder ; sinon la supprimer.

---

## Commentaires à coller sous les posts de la discipline

Compte KPI, en **commentaire du post de la discipline** (pas sous le partage), une fois le relais KPI publié.
`[LIEN DU RELAIS]` = l'adresse de **notre** partage sur la page KPI, pas celle du post d'origine (voir ci-dessous).

**Sous la case n° 15 (carton noir), à coller le jeudi 17 décembre**

> ⬛ Côté KPI : le carton noir est déjà dans la console de scoring, voir comment ici 👉 [LIEN DU RELAIS]

**Sous la case n° 17 (chrono de tir 60 / 40), à coller le samedi 19 décembre**

> ⏱️ Côté KPI : le chrono 60 / 40 est déjà dans la console de scoring, voir comment ici 👉 [LIEN DU RELAIS]

**Où trouver les adresses**

- *Post d'origine de la discipline* : c'est ce que l'on **partage** sur la page KPI. Une publication programmée n'a
  d'adresse utilisable qu'une fois publiée : le jour J, ouvrir le post sur la page de la discipline, puis « Partager ».
- *`[LIEN DU RELAIS]`* : l'adresse de notre partage, une fois publié (horodatage du post > « Copier le lien »).

## Produire les visuels

Les 3 visuels sont dessinés dans [visuels.html](visuels.html) (un `<section class="visuel">` par relais) ; les PNG
sont écrits **hors du dépôt**, comme ceux du [kit de relais](../../visuels/kit-relais/README.md), dans
`~/Documents/dev/kpi_exports/relais-kpi/`.

```bash
(cd DOC/communication/visuels/kit-relais && npm install)   # une fois : fournit Playwright
python3 -m http.server 8765 --bind 127.0.0.1 &      # depuis la racine du dépôt (polices de kpi-layer)
node DOC/communication/avent-reglement-2027/relais-kpi/scripts/export.cjs
pkill -f "[h]ttp.server 8765"
```

Le script cherche Playwright dans les `node_modules` du kit de relais ; `NODE_PATH` n'est plus nécessaire.

## Décision en attente : avancer la communication globale ?

Les trois relais portent sur admin2, déjà en production mais jamais annoncé. Faut-il avancer la bascule du site
public (plan § 0 : semaine du 7 déc.) et la communication globale sur app2 / app3 / admin2 avant le 15 déc. ?

**Recommandation : non, ne rien avancer.** Les relais deviennent eux-mêmes la première annonce d'admin2, sans
promesse de date. Garder la bascule du site public à la date du plan et sa communication après elle (plan § 6, phase 0).
Seul le carton noir dépend d'une mise en production (avant le 15 déc.), avec le repli ci-dessus.
