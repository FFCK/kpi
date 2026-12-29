# Specs du site public (app3)

Specs fonctionnelles et techniques du nouveau site public `kayak-polo.info` (app3, Nuxt 4 SSR), écrites
**avant** l'implémentation. Stratégie d'ensemble :
[PUBLIC_SITE_REDESIGN_STRATEGY.md](../../developer/in-progress/PUBLIC_SITE_REDESIGN_STRATEGY.md).
Principes de code et *Definition of Done* : [CLEAN_CODE.md](../../developer/guides/CLEAN_CODE.md).

## Processus

1. **Rédiger la spec** à partir du modèle ci-dessous, statut `📝 Brouillon`.
2. **Valider** : relecture par le porteur du projet → statut `✅ Validée`. Les questions ouvertes sont
   tranchées avant de coder.
3. **Implémenter en TDD** : chaque critère d'acceptation (`XXX-nn`) a au moins un test qui le cite dans son
   nom. Statut `🛠 En cours`.
4. **Livrer** sur `beta.*` (préprod puis prod) → statut `🚀 Livrée (beta)`. À la bascule → `🌐 En ligne`.

Une évolution d'une page livrée commence par la mise à jour de sa spec (critères ajoutés ou modifiés).

## Index

| Spec | Objet | Phase | Statut |
|---|---|---|---|
| [SITE_PLATFORM.md](SITE_PLATFORM.md) | Socle technique : app3 SSR, `kpi-layer`, environnements, domaines beta, non-indexation, santé, déploiement | 1 | ✅ Validée (retours du 08/10/2026 intégrés) — 🚀 Livrée (beta) |
| [SITE_LAYOUT.md](SITE_LAYOUT.md) | Template général : en-tête, contenu, pied de page, thème, accessibilité, SEO par défaut | 1 | ✅ Validée (retours du 08/10/2026 intégrés) — 🚀 Livrée (beta) |
| [SITE_NAVIGATION.md](SITE_NAVIGATION.md) | Menus et sous-menus, repli vers le legacy, navigation mobile, langue | 1 | ✅ Validée (retours du 08/10/2026 intégrés) — 🚀 Livrée (beta) |
| [PAGE_HOME.md](PAGE_HOME.md) | Page d'accueil (version phase 1, évolutions phase 4a) | 1 | ✅ Validée (retours du 08/10/2026 intégrés) — 🚀 Livrée (beta) |
| [API_PUBLIC_RESULTS.md](API_PUBLIC_RESULTS.md) | api2 : endpoints publics des résultats, refactorisation sans régression pour app2 | 2 | ✅ Validée — 🚀 Livrée (beta) |
| [PAGE_COMPETITIONS.md](PAGE_COMPETITIONS.md) | Liste des compétitions d'une saison et d'un groupe, classements compacts | 2 | ✅ Validée — 🚀 Livrée (beta) |
| [PAGE_COMPETITION.md](PAGE_COMPETITION.md) | Page compétition et ses onglets (games, pitches, info, progress, ranking, stats) | 2 | ✅ Validée — 🚀 Livrée (beta) |
| [PAGE_EVENT_GROUP.md](PAGE_EVENT_GROUP.md) | Vues agrégées événement et groupe (matchs, terrains) | 2 | ✅ Validée — 🚀 Livrée (beta) |
| [API_PUBLIC_TRANSVERSE.md](API_PUBLIC_TRANSVERSE.md) | api2 : calendrier, ICS, historique, équipes, clubs, recherche | 3 | ✅ Validée — 🚀 Livrée (beta) |
| [PAGE_CALENDAR.md](PAGE_CALENDAR.md) | Calendrier + abonnements ICS | 3 | ✅ Validée — 🚀 Livrée (beta) |
| [PAGE_HISTORY.md](PAGE_HISTORY.md) | Historique et palmarès | 3 | ✅ Validée — 🚀 Livrée (beta) |
| [PAGE_TEAM.md](PAGE_TEAM.md) | Recherche d'équipe et fiche équipe | 3 | ✅ Validée — 🚀 Livrée (beta) |
| [PAGE_CLUBS.md](PAGE_CLUBS.md) | Clubs : liste, carte, fiche (remplace aussi les logos) | 3 | ✅ Validée — 🚀 Livrée (beta) |
| [FEATURE_SEARCH.md](FEATURE_SEARCH.md) | Recherche globale | 3 | ✅ Validée — 🚀 Livrée (beta) |
| [FEATURE_CMS.md](FEATURE_CMS.md) | Module éditorial : modèle de contenu, droits Rédacteur, api2, écrans app4, médias, reprise WordPress | 4a | ✅ Validée (11/10/2026) — 🚀 Livrée (beta) |
| [PAGE_NEWS.md](PAGE_NEWS.md) | Actualités : liste, article, catégories, partage, RSS | 4a | ✅ Validée (11/10/2026) — 🚀 Livrée (beta) |
| [PAGE_PHOTOS.md](PAGE_PHOTOS.md) | Albums photos publics, visionneuse, liens depuis la photo du jour et le menu | 5 | Demandée et codée le 29/12/2026 |
| [PAGE_CONTENT.md](PAGE_CONTENT.md) | Pages éditoriales, menu « Le kayak-polo », accueil éditorial | 4a | ✅ Validée (11/10/2026) — 🚀 Livrée (beta) |
| [FEATURE_FORMS.md](FEATURE_FORMS.md) | Formulaires d'inscription, liste publique, HelloAsso, anti-spam, RGPD | 4b | ✅ Validée (11/10/2026) — 🚀 Livrée (beta) |
| [FEATURE_ANALYTICS.md](FEATURE_ANALYTICS.md) | Mesure d'audience Matomo sans cookie (app3, correction app2/app4, legacy), 404, recherche interne | 5 | ✅ Validée (12/11/2026) — 🛠 En cours |
| [FEATURE_MATCH_MEDALS.md](FEATURE_MATCH_MEDALS.md) | Médailles de match (équipes, joueurs, arbitres) et statistiques de timeline et d'arbitrage, publication par surface (app2, app3), catalogue admin (app4) | transverse | ✅ Validée (09/11/2026) — 🛠 Implémentée, à déployer |
| [FEATURE_MEDAL_SHARING.md](FEATURE_MEDAL_SHARING.md) | Partage des médailles sur les réseaux sociaux (carte image, QR code, page de partage), page « Dernières médailles », mesure Matomo | transverse | ✅ Validée (16/12/2026) |
| [PUBLIC_DISPLAY_RULES.md](PUBLIC_DISPLAY_RULES.md) | Règles d'affichage public par profil de compétition (Divers, MULTI, CP, CHPT, Privé) : accueil, calendrier, ICS, onglets, direct, app2 ; catalogue `public-display` | transverse | ✅ Validée (06/12/2026) — 🛠 Implémentée, à déployer |
| [FEATURE_EVENT_PICTOGRAM.md](FEATURE_EVENT_PICTOGRAM.md) | Pictogramme de l'événement (« billet étoilé ») : app3, app2, app4, PDF, kit de communication | transverse | ✅ Validée (19/12/2026) |
| [SITE_REDIRECTS.md](SITE_REDIRECTS.md) | Redirections 301 de la bascule de `www` : legacy `kp*.php`, WordPress, `beta.*`, sitemap, Search Console, suivi des 404 | 5 | 📝 Brouillon |
| [WORDPRESS_RETIREMENT.md](WORDPRESS_RETIREMENT.md) | Retrait de WordPress : médias restants versés dans la médiathèque, 301 des anciennes adresses `wp-content/uploads`, archive finale, arrêt de `dbwp`, nettoyage | 6 | ✅ Validée (20/12/2026) |
| [maquettes/](maquettes/README.md) | Modernisation de l'interface : maquettes HTML de toutes les pages, décisions de design | — | ✅ Validées (22/10/2026) — specs à mettre à jour page par page |

> Les specs de l'**administration** (app4) restent dans [DOC/specs/](../) (`PAGE_*.md`) ; les écrans du module
> éditorial et des formulaires : [PAGE_CMS.md](../PAGE_CMS.md).

## Modèle de spec

```markdown
# <Titre>

**Phase** : n — **Statut** : 📝 Brouillon — **Route(s)** : `/…` — **Remplace** : `kp….php`

## 1. Objectif
Une ou deux phrases : à quoi sert la page, pour qui.

## 2. Contenu et comportement
Ce qui est affiché, dans quel ordre, avec quelles interactions. Cas vides et erreurs.

## 3. Données
Endpoints api2 (existants / à créer), champs utilisés, règles de publication, cache (`routeRules`).

## 4. SEO et accessibilité
Titre, description, données structurées, points d'accessibilité spécifiques.

## 5. Critères d'acceptation
- **XXX-01** — Étant donné …, quand …, alors … (testable)

## 6. Hors périmètre / questions ouvertes
```
