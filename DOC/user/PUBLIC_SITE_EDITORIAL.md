# Rubrique Éditorial — gérer le contenu du nouveau site public

**Statut** : ✅ En production (17/10/2026) — site public servi sur `beta.kayak-polo.info` jusqu'à la bascule de `www`
**Accès** : Administration (app4) › **Admin › Éditorial**
**Specs** : [FEATURE_CMS.md](../specs/public/FEATURE_CMS.md), [FEATURE_FORMS.md](../specs/public/FEATURE_FORMS.md),
[PAGE_CMS.md](../specs/PAGE_CMS.md)

La rubrique Éditorial remplace l'administration WordPress : actualités, pages, médias, menu « Le kayak-polo », page
d'accueil et formulaires d'inscription du nouveau site public sont gérés depuis l'Administration KPI.

---

## Qui peut faire quoi ?

| Action | Rédacteur | Profils 1–2 |
|---|:---:|:---:|
| Articles, pages, médias, formulaires et inscriptions | ✅ | ✅ |
| Menu « Le kayak-polo », blocs d'accueil, redirections | ❌ | ✅ |
| Supprimer un article, une page, un média | ❌ | ✅ |

Le droit **Rédacteur** s'attribue dans la fiche d'un utilisateur (Admin › Utilisateurs) : case **« Rédacteur du site
public »** (profils 1–2 seulement). Le menu Admin affiche alors la rubrique Éditorial.

---

## Articles (actualités)

1. **Éditorial › Articles › Nouvel article**.
2. Onglets **FR / EN** : titre, chapô et corps (barre d'outils : titres, gras, listes, liens, citation, image de la
   médiathèque, tableau, vidéo YouTube / Vimeo par son adresse). La version anglaise est facultative : à défaut, le
   texte français est affiché.
3. Panneau de droite :
   - **catégories** (au moins une pour publier) : Équipes de France ; Compétitions nationales ; Compétitions
     régionales, open et internationales ; Règlements et vie fédérale ;
   - **signature** (texte libre, par défaut « La CNA Kayak-Polo ») ;
   - **image de une** ;
   - **liens** vers des compétitions, événements ou clubs : l'article apparaît aussi sur leurs pages ;
   - **date de publication** : une date future programme l'article ;
   - **SEO** (titre et description pour les moteurs de recherche).
4. **Prévisualiser** ouvre l'article tel qu'il sera publié (lien valable 15 minutes), puis **Publier**.

Le site public est mis à jour **immédiatement** à chaque publication. Un brouillon est sauvegardé automatiquement dans
le navigateur toutes les 30 secondes et proposé à la réouverture.

## Tableaux, images, liens et source HTML dans l'éditeur

- **Tableau** : dans un tableau, une seconde barre apparaît (ligne ou colonne avant / après, supprimer la ligne, la
  colonne ou le tableau, fusionner / scinder les cellules, ligne d'en-tête).
- **Image** : cliquez sur une image pour choisir sa largeur (100 à 600 px, ou taille d'origine) ; la hauteur suit.
- **Lien** : cliquez dans un lien pour modifier, dans la fenêtre qui s'ouvre à côté, son texte, son adresse et
  « Ouvrir dans un nouvel onglet », puis **Appliquer** (ou **Retirer le lien**). La case est cochée d'office pour un
  site externe ou un document (PDF), décochée pour une page du site. Le bouton « Lien » de la barre crée un lien sur le
  texte sélectionné avec le même formulaire ; un document inséré depuis la médiathèque s'ouvre dans un nouvel onglet.
- **Source HTML** (dernier bouton de la barre) : affiche le HTML du contenu pour le copier, le coller ou le corriger,
  puis **Appliquer**. Ce qui n'est pas autorisé (styles, scripts, balises inconnues) est retiré à l'enregistrement.

## Pages

Mêmes outils que les articles, sans catégories ni signature, avec une **page parente** : l'adresse suit
l'arborescence (`/le-kayak-polo/arbitrage`). Certaines adresses sont réservées aux pages du site (`calendar`,
`news`, `teams`…) et refusées.

## Médiathèque

- Envoi par glisser-déposer ou sélection, un ou plusieurs fichiers à la fois : JPEG, PNG, WebP, PDF (20 Mo
  maximum). Une fenêtre demande alors l'**album**, le **texte alternatif** FR / EN (pré-rempli avec le titre de
  l'album, modifiable) et le **crédit**, appliqués à tous les fichiers envoyés. La case **« Réduire les photos trop
  grandes »** (cochée par défaut) ramène le plus grand côté d'une photo à 2560 px : largement assez pour un affichage
  plein écran, pour un poids de 0,5 à 2 Mo au lieu de 4 à 12 Mo. Les métadonnées des photos (position GPS…) sont
  toujours supprimées, et les variantes affichées par le site (jusqu'à 1920 px) générées automatiquement.
- **Sélection multiple** : cochez des vignettes (ou « Tout sélectionner » pour la page) ; la colonne de droite permet
  alors de changer d'un coup le texte alternatif, le crédit ou l'album de toute la sélection. Seuls les champs que
  vous modifiez sont enregistrés (« Valeurs multiples » signale un champ qui diffère d'un média à l'autre).
- **Texte alternatif** obligatoire pour une image (accessibilité) : c'est lui que lisent les lecteurs d'écran et
  qui s'affiche si l'image ne se charge pas. Le **crédit** saisi s'affiche sous l'image (« © … »), dans le corps des
  articles et des pages, sous l'image de une et dans la visionneuse. Le site reprend toujours la fiche **actuelle** :
  corriger le texte alternatif ou le crédit dans la médiathèque suffit, sans réinsérer l'image (une minute au plus).
- **Remplacer le fichier** garde la même adresse : les articles qui l'utilisent sont mis à jour.
- **Albums** : les médias utilisés par les articles et les pages sont rangés automatiquement dans les albums
  « Articles » et « Pages ».

## Menu, accueil, redirections (profils 1–2)

- **Menu « Le kayak-polo »** : jusqu'à **trois niveaux** (entrée, sous-entrée, sous-sous-entrée), chaque entrée
  menant à une page, un article ou une adresse ; ordre avec les flèches haut / bas.
- **Accueil** : bandeau d'alerte (information ou important, avec dates d'affichage), articles à la une, dernières
  actualités, partenaires, photo du jour ; chaque bloc s'active et s'ordonne.
  - **Partenaires** : nom, site et logo (la vignette du logo s'affiche à côté du bouton « Changer le logo ») ; sur
    le site, le nom apparaît centré sous le logo.
  - **Photo du jour** : choisissez un ou plusieurs albums de la médiathèque. Chaque jour, une photo de ces albums est
    tirée au hasard et affichée sous les dernières actualités, avec sa légende (le texte alternatif de la fiche) et
    son crédit : renseignez-les dans la médiathèque. Sans album choisi, ou si les albums ne contiennent aucune image,
    rien n'est affiché.
- **Redirections** : anciennes adresses (notamment celles de WordPress) renvoyées vers les nouvelles pages.

## Formulaires d'inscription

1. **Éditorial › Formulaires › Nouveau** : titre, introduction, événement ou compétition rattachés (le formulaire
   est alors proposé sur leur page), champs (texte, e-mail, téléphone, nombre, date, listes, club, compétition…).
2. **Ouverture** : dates, nombre de places, liste d'attente, confirmation **automatique** ou **manuelle** (ex. après
   réception du paiement), lien de paiement (HelloAsso…), e-mails des organisateurs.
3. **Liste publique** (facultative) : seules les colonnes non personnelles choisies sont publiées, jamais e-mail ni
   téléphone.
4. **Inscriptions** : confirmer (un e-mail part au déclarant), mettre en attente, annuler ; **export** CSV / Excel ;
   journal des e-mails avec renvoi d'un envoi en échec.

Les inscriptions sont supprimées automatiquement à la fin de leur durée de conservation (RGPD) ; le nombre
d'inscrits est conservé.

---

## Questions fréquentes

- **Je ne vois pas la rubrique Éditorial** : demandez le droit Rédacteur à un administrateur (profil 1–2).
- **Mon article n'apparaît pas** : vérifiez son statut (publié), sa date de publication (pas dans le futur) et
  qu'il a au moins une catégorie.
- **Une entrée de menu n'apparaît pas** : sa cible (page ou article) n'est pas publiée.
