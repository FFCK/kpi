# Calendrier de l'avent du règlement 2027-2030

Communication de la **page Facebook de la discipline** (FFCK kayak-polo) : une nouveauté du règlement sportif
2027-2030 par jour, du 1er au 25 décembre 2026. C'est le « fil règlement » du
[plan de communication KPI](../../developer/in-progress/PLAN_COMMUNICATION_SAISON_2027.md) (§ 4, chantiers C13 et C17) :
la page de la discipline **publie d'abord** la règle, les comptes KPI **relaient ensuite** avec la partie outil.

- Textes prêts à publier : [TEXTES.md](TEXTES.md)
- Visuels : [gabarit.html](gabarit.html) (mise en page) et [posts.js](posts.js) (contenu des 25 cases)
- Relais des comptes KPI (cases 3, 15 et 17) : [relais-kpi/RELAIS_KPI.md](relais-kpi/RELAIS_KPI.md)

## Charte (distincte de la communication KPI)

| | Avent du règlement | Communication KPI |
|---|---|---|
| Signature | Logo **CNA kayak-polo** | KPI / FFCK univers Compétition |
| Fond | Papier clair `#f6f1e8` | Sombre `#1e1e1c` |
| Accent | Orange CNA `#f15a2a` + les 4 cartons | Bleus et rouges FFCK |
| Image | Case de calendrier, texte seul, aucune capture | Captures de l'application |

Polices : Agency FB (titres, chiffres) et Raleway (texte), celles du site. Format 1080×1350.
Variante `.post.noir` pour les cases du carton noir (15, 19, 20, 22).

## Synchronisation avec les comptes KPI

| Case | Sujet | Relais KPI (48 h) |
|---|---|---|
| 3 (jeu. 3 déc.) | Objectif zéro papier | sam. 5 déc. : console de marque, feuilles de présence |
| 4 (ven. 4 déc.) | Nouvelles règles de surclassement | sam. 5 déc. ou plus tard : vérification des compositions (surclassement) dans KPI, une fois les nouvelles règles appliquées |
| 15 (mar. 15 déc.) | Carton noir | jeu. 17 déc. |
| 17 (jeu. 17 déc.) | Chrono de tir 60 / 40 | sam. 19 déc. |
| 21-22 | Suspensions, départage | janvier (pause KPI du 21 déc. au 3 janv.) |

Si le carton noir et le chrono 60 / 40 ne sont pas encore en production dans KPI (C14, C15), le relais devient
« ça arrive dans KPI » avec une maquette ; la démonstration complète reste à sa date du plan KPI.

## Produire les visuels

1. Modifier le contenu d'une case dans `posts.js` (le gabarit génère les 25 visuels ; un titre trop long
   est réduit automatiquement, un corps qui déborde est signalé à l'export).
2. Servir la racine du dépôt et exporter :

```bash
python3 -m http.server 8765 --bind 127.0.0.1 &
node DOC/communication/avent-reglement-2027/scripts/export.cjs
```

Les PNG arrivent dans `exports/` (ignoré par git).
