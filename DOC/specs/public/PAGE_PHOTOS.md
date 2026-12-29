# Page « Photos » (albums publics)

> Site public app3. Évolution de [PAGE_CONTENT.md](PAGE_CONTENT.md) (photo du jour, menu « Le kayak-polo ») ;
> administration : [PAGE_CMS.md](../PAGE_CMS.md) § 4 bis.

## 1. Publication des albums

Un album de la médiathèque est **privé** par défaut. Un Rédacteur peut le **rendre public** : il apparaît alors sur
le site, avec ses **images** (un PDF ou un autre document n'y est jamais montré). Un album public peut en plus être
**inclus dans la photo du jour** (profils 1–2) ; le rendre privé l'en retire.

Au déploiement, les albums que le bloc « Photo du jour » utilisait déjà sont rendus publics et restent dans la
photo du jour.

## 2. Pages

| Route | Contenu |
|---|---|
| `/photos` | les albums publics qui ont au moins une image, par titre décroissant (titres préfixés par la date) : couverture (celle de l'album, sinon sa première image), titre FR / EN, nombre de photos |
| `/photos/{slug}` | les miniatures de l'album, dans l'ordre d'envoi ; un clic ouvre la visionneuse |

**Visionneuse** : image en grand, légende (texte alternatif) et crédit, position « n sur total », précédente /
suivante (boutons, flèches du clavier, balayage tactile), bande de miniatures, **diaporama** (lecture / pause,
une image toutes les 5 s, arrêté à la fermeture et jamais lancé d'office), Échap pour fermer.
`/photos/{slug}?photo={id}` ouvre la visionneuse sur cette photo.

**Partage** : le bouton « Partager » des articles ([PAGE_NEWS.md](PAGE_NEWS.md) § 2.2.6) est repris sous le titre de
l'album (adresse de l'album) et dans la visionneuse (adresse de la photo affichée, `?photo={id}`). L'aperçu d'un lien
partagé (Open Graph) montre la photo désignée, sinon la première de l'album.

## 3. Depuis la photo du jour

Sur l'accueil, la photo du jour est un lien vers son album, visionneuse ouverte sur elle ; un bouton
« Voir les albums photos » sous la légende mène à `/photos`.

## 4. Menu « Le kayak-polo »

Dans app4 (Éditorial › Menu), le type de cible **« Galerie photos »** ajoute une entrée vers `/photos`, sans
destination à saisir. Elle ouvre la page dans le même onglet, dans la langue courante, et n'est montrée que s'il
existe au moins un album public avec une image.

## 5. Données et cache

`GET /albums` (liste), `GET /albums/{slug}` (album public, images seules). `/photos` et `/photos/{slug}` : cache de
5 minutes, purgé quand la publication ou le titre d'un album change. `sitemap.xml` contient `/photos`. `photos` est
un slug réservé (aucune page éditoriale ne peut le prendre).

## 6. Critères d'acceptation

- **PHO-01** — `GET /albums` ne liste que les albums publics ayant au moins une image, par titre décroissant (titres préfixés par
  la date), avec titre localisé, nombre d'images et couverture.
- **PHO-02** — `GET /albums/{slug}` répond 404 pour un album privé ou inconnu ; sinon ses seules images, chacune
  avec son `id`.
- **PHO-03** — `/photos` affiche une carte par album (couverture, titre, nombre de photos) avec un lien vers
  l'album ; sans album, un message ; api2 indisponible, un message d'indisponibilité.
- **PHO-04** — `/photos/{slug}` affiche les miniatures ; un clic ouvre la visionneuse sur la photo choisie ;
  album privé ou inconnu → 404 du site.
- **PHO-05** — La visionneuse navigue par boutons, flèches et balayage, en boucle ; la bande de miniatures choisit
  une photo et marque la courante ; le diaporama avance toutes les 5 s et s'arrête en pause ou à la fermeture.
- **PHO-06** — `?photo={id}` ouvre la visionneuse sur cette photo ; un identifiant inconnu est ignoré.
- **PHO-07** — La photo du jour mène à son album (`?photo=` la photo) et un bouton mène à `/photos`.
- **PHO-08** — L'entrée de menu « Galerie photos » mène à `/photos` en lien interne ; sans album public avec
  image, elle est masquée.
- **PHO-09** — L'album et la visionneuse proposent « Partager », comme un article (NEWS-05) ; dans la visionneuse,
  l'adresse partagée est celle de la photo affichée, le titre sa légende (sinon le titre de l'album), et ouvrir le
  partage arrête le diaporama.
- **PHO-10** — `og:title`, `og:url` et `og:image` d'un album décrivent la photo de `?photo=`, sinon la première.
