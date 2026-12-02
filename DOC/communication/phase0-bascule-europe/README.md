# Phase 0 — bascule du site et Save the date Europe

Recette des deux visuels 1080×1350 de la phase 0 ([plan § 6](../../developer/in-progress/PLAN_COMMUNICATION_SAISON_2027.md)).
Textes prêts à publier : [TEXTES.md](TEXTES.md). Livrables : `~/Documents/dev/kpi_exports/phase0-bascule-europe/`,
hors du dépôt. Même méthode que [kit-relais](../visuels/kit-relais/README.md) ([GUIDE_PRODUCTION.md](../visuels/GUIDE_PRODUCTION.md) § 8).

| Visuel (`visuels.html`) | Contenu |
|---|---|
| `#v1` Le site change d'habit | Texte seul, aucune capture, bascule du 7 décembre |
| `#v2` Save the date | Texte seul : Europe, Thury-Harcourt (14), 22-26 septembre 2027 |

```bash
npm install
# servir la RACINE du dépôt (les polices viennent de sources/kpi-layer) :
cd ../../.. && python3 -m http.server 8765 --bind 127.0.0.1 &
cd - && npm run export     # CHROMIUM_PATH=/opt/pw-browsers/chromium si le navigateur de Playwright manque
pkill -f "[h]ttp.server 8765"
```
