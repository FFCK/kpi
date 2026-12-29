# Rubrique Éditorial — gérer le contenu du nouveau site public

**Statut** : ✅ En production (17/10/2026) — site public servi sur `beta.kayak-polo.info` jusqu'à la bascule de `www`
**Accès** : Administration (app4) › **Admin › Éditorial**
**Specs** : [FEATURE_CMS.md](../specs/public/FEATURE_CMS.md), [FEATURE_FORMS.md](../specs/public/FEATURE_FORMS.md),
[PAGE_CMS.md](../specs/PAGE_CMS.md)

La rubrique Éditorial remplace l'administration WordPress : actualités, pages, médias, menu « Le kayak-polo », page
d'accueil et formulaires d'inscription du nouveau site public sont gérés depuis l'Administration KPI.

---

## Qui peut faire quoi ?

| Action | Rédacteur | Profil 2 | Profil 1 |
|---|:---:|:---:|:---:|
| Articles, pages, médias, formulaires et inscriptions | ✅ | ✅ | ✅ |
| Supprimer un article, une page, un média, un formulaire | ❌ | ✅ | ✅ |
| Donner le droit Rédacteur | ❌ | ✅ | ✅ |
| Menu « Le kayak-polo », blocs d'accueil, redirections | ❌ | ❌ | ✅ |
| Catégories des actualités | ❌ | ❌ | ✅ |

Le droit **Rédacteur** s'attribue dans la fiche d'un utilisateur (Admin › Utilisateurs) : case **« Rédacteur du site
public »** (profils 1–2 seulement). Le menu Admin affiche alors la rubrique Éditorial.

---

## Articles (actualités)

1. **Éditorial › Articles › Nouvel article**.
2. Onglets **FR / EN** : titre, chapô et corps (barre d'outils : titres, gras, listes, liens, citation, image de la
   médiathèque, tableau, vidéo YouTube / Vimeo par son adresse). La version anglaise est facultative : à défaut, le
   texte français est affiché.
3. Panneau de droite :
   - **catégories** (au moins une pour publier) : au départ Équipes de France ; Compétitions nationales ;
     Compétitions régionales, open et internationales ; Règlements et vie fédérale. Le profil 1 les gère dans
     **Éditorial › Catégories** : ajouter (libellés FR / EN, adresse tirée du libellé FR si on la laisse vide),
     renommer, changer l'ordre par les flèches, supprimer une catégorie qu'aucun article n'utilise. L'adresse d'une
     catégorie (`/news?category=…`) ne change plus après sa création ;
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
  site externe ou un document (PDF, tableur…), décochée pour une page du site. Le bouton « Lien » de la barre crée un
  lien sur le texte sélectionné avec le même formulaire ; un document inséré depuis la médiathèque s'ouvre dans un
  nouvel onglet. **Choisir dans la médiathèque** fait pointer le lien vers un média (recherche comprise) ; pour un
  lien vers un document de la médiathèque, la fenêtre rappelle le document (icône, nom) et propose **Changer le
  document**. Le texte du lien prend le nom du nouveau fichier s'il était vide ou portait le nom de l'ancien.
- **Icône des documents** : un lien vers un PDF, un document Word / OpenDocument, un tableur (Excel, ODS, CSV) ou une
  présentation est précédé d'une petite pastille colorée portant son extension, dans l'éditeur comme sur le site.
- **Source HTML** (dernier bouton de la barre) : affiche le HTML du contenu pour le copier, le coller ou le corriger,
  puis **Appliquer**. Ce qui n'est pas autorisé (styles, scripts, balises inconnues) est retiré à l'enregistrement.

## Pages

Mêmes outils que les articles, sans catégories ni signature, avec une **page parente** : l'adresse suit
l'arborescence (`/le-kayak-polo/arbitrage`). Certaines adresses sont réservées aux pages du site (`calendar`,
`news`, `teams`…) et refusées.

## Médiathèque

- Envoi par glisser-déposer ou sélection, un ou plusieurs fichiers à la fois : images JPEG, PNG, WebP ; documents
  PDF, Word (doc, docx), Excel (xls, xlsx), PowerPoint (ppt, pptx), OpenDocument (odt, ods, odp), CSV (20 Mo
  maximum). Une fenêtre demande alors l'**album**, le **texte alternatif** FR / EN (pré-rempli avec le titre de
  l'album, modifiable), le **crédit** et les **mots clés**, appliqués à tous les fichiers envoyés. La même fenêtre
  s'ouvre quand on envoie un fichier depuis un article, une page ou l'accueil (bouton « Envoyer des fichiers » de la
  fenêtre « Médiathèque ») : un seul fichier envoyé y est choisi directement. La case **« Réduire les photos trop
  grandes »** (cochée par défaut) ramène le plus grand côté d'une photo à 2560 px : largement assez pour un affichage
  plein écran, pour un poids de 0,5 à 2 Mo au lieu de 4 à 12 Mo. Les métadonnées des photos (position GPS…) sont
  toujours supprimées, et les variantes affichées par le site (jusqu'à 1920 px) générées automatiquement.
- **Mots clés** : étiquettes libres pour retrouver les médias (« international », « jeunes », « arbitres »,
  « situation de jeu », « table de marque »…). Tapez-les et validez par Entrée ou une virgule, ou cliquez sur un mot
  clé proposé (déjà utilisés ou liste de départ). Ils ne sont pas affichés sur le site.
- **Rechercher** : le champ de recherche trouve les médias par nom de fichier, texte alternatif, album ou mot clé
  (tous les mots tapés doivent être trouvés, sans tenir compte des majuscules ni des accents) ; les filtres type,
  album et mot clé s'y ajoutent. Les mêmes outils sont dans la fenêtre « Médiathèque » de l'éditeur, de l'image de
  une, des logos de partenaires et des liens.
- **Fiche d'un média** (clic sur une vignette) : son adresse (`/media/…`) s'affiche au-dessus du bouton **Copier
  l'adresse** ; un clic sur l'aperçu d'une image l'agrandit en plein écran (un clic ou Échap pour refermer).
- **Sélection multiple** : cochez des vignettes (ou « Tout sélectionner » pour la page) ; la colonne de droite permet
  alors de changer d'un coup le texte alternatif, le crédit ou l'album de toute la sélection, d'**ajouter des mots
  clés** à tous les médias cochés ou d'en **retirer** un (cliquez sur sa pastille, qui indique combien de médias de
  la sélection le portent ; recliquez pour annuler). Seuls les champs que
  vous modifiez sont enregistrés (« Valeurs multiples » signale un champ qui diffère d'un média à l'autre).
  **Supprimer la sélection** (profils 1–2) supprime, après confirmation, les médias cochés qui ne sont utilisés
  nulle part ; ceux qui sont utilisés sont gardés et restent cochés, avec un message qui les compte.
- **Texte alternatif** obligatoire pour une image (accessibilité) : c'est lui que lisent les lecteurs d'écran et
  qui s'affiche si l'image ne se charge pas. Le **crédit** saisi s'affiche sous l'image (« © … »), dans le corps des
  articles et des pages, sous l'image de une et dans la visionneuse. Le site reprend toujours la fiche **actuelle** :
  corriger le texte alternatif ou le crédit dans la médiathèque suffit, sans réinsérer l'image (une minute au plus).
- **Remplacer le fichier** garde la même adresse : les articles qui l'utilisent sont mis à jour.
- **Albums** : les médias utilisés par les articles et les pages sont rangés automatiquement dans les albums
  « Articles » et « Pages ».

## Albums et galerie photos

**Éditorial › Albums** liste les albums de la médiathèque avec leur nombre d'images et de documents.

- **Renommer** : change le titre (FR / EN), pas l'adresse de l'album sur le site.
- **Public** : l'album apparaît sur la page **Photos** du site (`/photos`), avec ses images seulement (jamais les PDF).
  Un album est privé à sa création.
- **Photo du jour** (profils 1–2, album public) : chaque jour, une image des albums cochés est tirée au hasard et
  affichée sur l'accueil avec sa légende (texte alternatif) et son crédit. Un clic sur la photo ouvre son album.
- Pour mettre la page dans le menu : **Éditorial › Menu**, ajoutez une entrée de cible **Galerie photos** (elle
  n'apparaît sur le site que s'il existe un album public).

## Menu, accueil, redirections (profil 1)

- **Menu « Le kayak-polo »** : jusqu'à **trois niveaux** (entrée, sous-entrée, sous-sous-entrée), chaque entrée
  menant à une page, un article, une adresse ou la galerie photos ; ordre avec les flèches haut / bas.
- **Accueil** : bandeau d'alerte (information ou important, avec dates d'affichage), articles à la une, dernières
  actualités, partenaires, photo du jour ; chaque bloc s'active et s'ordonne.
  - **Partenaires** : nom, site et logo (la vignette du logo s'affiche à côté du bouton « Changer le logo ») ; sur
    le site, le nom apparaît centré sous le logo.
  - **Photo du jour** : seul le sélecteur « Affiché » se règle ici. Les albums utilisés se choisissent dans
    **Éditorial › Albums**.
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
