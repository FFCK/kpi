# Pages éditoriales, menu éditorial et accueil éditorial

**Phase** : 4a — **Statut** : ✅ Validée (11/10/2026) — 🚀 Livrée (beta) — **Routes** : `/{slug}`, `/{parent}/{slug}` (+ `/en/…`)
— **Remplace** : pages WordPress, widgets d'accueil (Feature a Page Widget, Classic Widgets)
**Données** : [FEATURE_CMS.md](FEATURE_CMS.md) § 5.1 — **Fait évoluer** : [PAGE_HOME.md](PAGE_HOME.md),
[SITE_NAVIGATION.md](SITE_NAVIGATION.md)

## 1. Objectif

Publier les contenus permanents (présentation du kayak-polo, règlements, arbitrage, contacts, documents) dans
le gabarit du site, les rendre accessibles par un menu administrable, et rendre l'accueil éditorial.

## 2. Pages éditoriales

1. Route attrape-tout `/[...slug]` résolue **après** toutes les routes applicatives : `GET /pages/{slug}` (dernier
   segment, la hiérarchie parent / enfant doit correspondre au chemin, sinon 301 vers le bon chemin).
2. Gabarit : fil d'Ariane (pages parentes), `<h1>`, corps (mêmes styles que les articles, PAGE_NEWS.md § 2.2.3 ;
   texte alternatif et crédit des images : NEWS-12),
   **sommaire** automatique si la page a au moins 3 titres `h2` (ancres), liste des sous-pages s'il y en a.
3. Documents de la médiathèque (PDF, Word, Excel, PowerPoint, OpenDocument, CSV) : lien précédé de l'icône de son
   type (CNT-11, 06/12/2026 ; remplace le « (PDF) » ajouté après le lien) ; la taille n'est pas connue du corps HTML
   (évolution possible : l'ajouter à l'insertion depuis la médiathèque).
4. Inconnue ou non publiée → 404 du site ; slug réservé : jamais servi par cette route (FEATURE_CMS.md § 6).

## 3. Menu éditorial

- `MAIN_MENU` reste la source des entrées « données » ; une entrée **« Le kayak-polo »** (`id: 'editorial'`) est
  insérée entre « Équipes et clubs » et « En direct » ; ses sous-entrées viennent de `GET /menu` (au rendu
  serveur, mises en cache avec la page), sur **trois niveaux** au plus (entrée, sous-entrée, sous-sous-entrée,
  13/10/2026) : le sous-menu les liste dans l'ordre, chaque niveau en retrait du précédent.
- Les règles de SITE_NAVIGATION.md s'appliquent (sous-menu au clic, Échap, mobile, entrée active).
- Menu vide ou api2 indisponible → l'entrée « Le kayak-polo » est masquée (NAV-05), le reste du menu est intact.

## 4. Accueil éditorial (évolution de PAGE_HOME.md)

Ordre : **bandeau d'alerte** (si actif) · **à la une** (1 à 3 articles mis en avant, grande carte) · **dernières
actualités** (3 cartes + lien « Toutes les actualités ») · prochains événements · événements récents (existants) ·
**partenaires** (logos avec liens, nouvel onglet). Chaque bloc est activable, ordonnable et masqué s'il est vide.

- Bandeau d'alerte : texte FR / EN, niveau (`info` bleu clair, `important` rouge), dates d'affichage ; rôle
  `status` (info) ou `alert` (important), non masquable en phase 4a.
- Partenaires : chaque logo est suivi du **nom du partenaire, centré sous le logo** (le nom seul s'il n'a pas de
  logo) ; le tout est le lien vers le site du partenaire.
- **Photo du jour** (04/12/2026) : une photo tirée au hasard parmi les images des albums **publics et inclus dans
  la photo du jour** (Admin › Éditorial › Albums), affichée **sous les dernières actualités** avec sa légende
  (texte alternatif de la fiche, FR / EN) et son crédit. Le bloc n'a pas d'autre réglage que « Affiché » et son
  ordre. Le tirage est fait par api2 et change **chaque jour** (même photo toute la journée, heure de Paris :
  cohérent avec le cache de l'accueil et avec le nom du bloc). Aucun affichage si le bloc est désactivé, si aucun
  album n'est inclus ou si ces albums ne contiennent aucune image (un PDF n'est jamais tiré). `GET /home` renvoie
  `{ kind: 'photo_of_day', photo: MediaView, photo_id, album: titre, album_slug }`. La photo et un bouton mènent à
  la galerie ([PAGE_PHOTOS.md](PAGE_PHOTOS.md) § 3).
- Les blocs viennent de `GET /home` ; si api2 échoue, l'accueil garde les blocs « événements » (dégradation
  identique à HOME-05).

## 5. Données et cache

`GET /pages/{slug}`, `GET /menu`, `GET /home`. Accueil inchangé (300 s), purgé à la publication (FEATURE_CMS.md
§ 5.4). Les pages éditoriales ont des chemins libres (`/{slug}`) : une règle de cache sur `/**` mettrait aussi en
cache les routes serveur (`/healthz`, `/_internal/purge`…), elles ne sont donc **pas mises en cache** par app3 et
sont lues dans api2 à chaque rendu (deux petites tables). Le menu éditorial, présent sur toutes les pages, purge
tout le cache quand il change (`/*`). `sitemap.xml` d'app3 agrège
`GET /sitemap/content.xml`.

## 6. SEO et accessibilité

Titre et description SEO de la page (sinon titre / premier paragraphe) ; données structurées `WebPage`, fil
d'Ariane `BreadcrumbList` ; sommaire dans un `<nav aria-label="Sommaire">`.

## 7. Critères d'acceptation

- **CNT-01** — `/{slug}` affiche une page publiée dans le gabarit ; inconnue ou brouillon → 404 ; une route
  applicative (`/calendar`…) n'est jamais masquée par une page.
- **CNT-02** — Une page enfant n'est servie que sous le chemin de son parent ; un autre chemin redirige (301).
- **CNT-03** — Le sommaire apparaît à partir de 3 titres `h2`, avec des ancres fonctionnelles.
- **CNT-08** — (maquettes du 22/10/2026) Colonne de lecture de 720 px ; le sommaire « Sur cette page » est à droite et **suit la lecture** (titre en cours marqué `aria-current="location"`, JavaScript) ; sur mobile il est au-dessus du texte.
- **CNT-04** — L'entrée « Le kayak-polo » liste les entrées de `GET /menu` (trois niveaux, imbriqués : une entrée qui a des sous-entrées les déroule sur place, bouton à `aria-expanded` ; le sous-menu contenant la page courante est ouvert d'office) ; menu vide ou erreur → entrée masquée ; api2 refuse un quatrième niveau (`too_deep`). Une entrée sans chemin (cible « sous-menu seul ») est un simple libellé non cliquable dont le clic déroule ses sous-entrées.
- **CNT-05** — L'accueil affiche les blocs actifs dans l'ordre configuré ; un bloc vide est masqué ; une erreur
  d'api2 laisse les blocs « événements ».
- **CNT-06** — Le bandeau d'alerte n'apparaît qu'entre ses dates, avec le rôle ARIA de son niveau.
- **CNT-09** — Le bloc Partenaires affiche, pour chaque partenaire, son logo puis son nom centré dessous (le nom
  seul sans logo), le tout dans un lien vers son site ouvert dans un nouvel onglet.
- **CNT-10** — Le bloc « Photo du jour » n'apparaît dans `GET /home` que s'il est actif et qu'au moins une image
  existe dans les albums publics inclus dans la photo du jour ; la photo vient de l'un de ces albums, est la même toute la journée et est
  affichée sous les dernières actualités avec sa légende et son crédit (`©`).
- **CNT-11** — Dans le corps d'une page ou d'un article, un lien vers un fichier `.pdf`, `.doc(x)`, `.odt`,
  `.xls(x)`, `.ods`, `.csv`, `.ppt(x)` ou `.odp` est précédé d'une icône décorative de sa famille (PDF, texte, tableur,
  présentation) qui porte l'extension ; aucun « (PDF) » n'est ajouté après (PAGE_CMS.md ADM-CMS-32).
- **CNT-12** — Une page publiée propose sous son contenu le bouton « Partager » des articles (NEWS-05), avec son
  adresse et son titre ; une prévisualisation ne le propose pas.
- **CNT-07** — `sitemap.xml` contient les pages et articles publiés, pas les brouillons.

## 8. Hors périmètre

Constructeur de mise en page par blocs, pages protégées par mot de passe, gestion des documents hors
médiathèque (la page Documents d'app4 reste en place).
