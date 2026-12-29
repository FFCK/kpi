# Spécification - Rubrique Éditorial (site public)

## Statut : ✅ Validée (11/10/2026) — 🚀 Livrée (beta) — phase 4 du site public

## 1. Vue d'ensemble

Écrans d'administration du contenu du site public (app3) : articles, pages, médiathèque, menu éditorial, blocs
d'accueil, redirections et formulaires d'inscription. Ils remplacent l'administration WordPress.
Specs fonctionnelles : [FEATURE_CMS.md](public/FEATURE_CMS.md), [FEATURE_FORMS.md](public/FEATURE_FORMS.md).

**Menu** : groupe **Admin › Éditorial** du menu d'administration (même mécanisme que Référentiels, Opérations,
Live, Droits), visible si l'utilisateur a la **capacité Rédacteur** ou un profil effectif ≤ 2.

**Routes** :

| Route | Écran | Accès |
|---|---|---|
| `/cms/articles`, `/cms/articles/new`, `/cms/articles/{id}` | Liste et édition des articles | Rédacteur, ≤ 2 |
| `/cms/pages`, `/cms/pages/new`, `/cms/pages/{id}` | Liste et édition des pages | Rédacteur, ≤ 2 |
| `/cms/media` | Médiathèque et albums | Rédacteur, ≤ 2 |
| `/cms/menu` | Menu « Le kayak-polo » | 1 |
| `/cms/home` | Blocs d'accueil | 1 |
| `/cms/redirects` | Redirections 301 | 1 |
| `/cms/categories` | Catégories des actualités | 1 |
| `/cms/forms`, `/cms/forms/new`, `/cms/forms/{id}`, `/cms/forms/{id}/entries` | Formulaires et inscriptions | Rédacteur, ≤ 2 |

**Contexte de travail** : non applicable (pages globales). Droits : [DROITS_PAR_PROFIL.md](DROITS_PAR_PROFIL.md)
§ Éditorial. La capacité Rédacteur s'attribue dans la fenêtre d'édition d'un utilisateur (case « Rédacteur du
site public », profils 1–2).

## 2. Articles

- **Liste** : titre, catégories, statut (badge : brouillon, programmé, publié, archivé), date de publication,
  dernière modification ; filtres statut et catégorie, recherche dans le titre ; pagination ; bouton « Nouvel
  article ».
- **Édition** (une page, deux colonnes sur grand écran) :
  - colonne principale : onglets **FR / EN** ; titre, slug (généré depuis le titre FR, modifiable), chapô, corps
    avec l'éditeur **TipTap** (barre : titres H2–H4, gras, italique, listes, lien, citation, image de la
    médiathèque, tableau, vidéo YouTube / Vimeo par URL, annuler / rétablir) ;
  - panneau latéral : statut et date de publication (programmation), **catégories** (cases à cocher, au moins une
    pour publier), **signature** (texte libre, défaut « La CNA Kayak-Polo »), image de une, liens vers
    compétitions / événements / clubs (**recherche par nom ou par code** : compétition par libellé ou « saison/code »,
    événement par nom, lieu ou numéro, club par nom ou code ; 2 caractères minimum, 15 résultats ; `GET /admin/cms/link-targets`), SEO (titre, description, aperçu) ;
  - actions : Enregistrer, Publier / Dépublier, **Prévisualiser** (en tête du panneau latéral, au-dessus de la dernière
    modification ; le panneau entier reste visible au défilement, ADM-CMS-35) (ouvre `beta.*/news/{slug}?preview=…` dans un
    nouvel onglet), Archiver ; profils 1–2 : Supprimer.
  - brouillon local : sauvegarde automatique dans le navigateur toutes les 30 s, proposée à la réouverture.
- Erreurs de validation affichées sous les champs (slug déjà pris, catégorie manquante à la publication…).
- En tête de page, une **flèche de retour** (icône seule, 20 px, même bouton que l'en-tête des pages d'administration)
  à gauche du titre ramène à la liste (ADM-CMS-19).

### 2.1 Catégories (profil 1, 06/12/2026)

Écran **Éditorial › Catégories**, visible du profil 1 seulement (ADM-CMS-33). La liste n'est plus figée par script :

- **ajout** : libellé FR (obligatoire), libellé EN (facultatif : repli sur le FR), adresse (`slug`, facultative :
  tirée du libellé FR) ; la catégorie arrive en dernière position ;
- **libellés** modifiables ligne par ligne ; l'**adresse ne change plus** après la création (elle figure dans les liens
  du site, `/news?category=…`) ;
- **ordre** : flèches monter / descendre (ordre des cases de l'édition d'un article et du filtre du site) ;
- **suppression** d'une catégorie qu'**aucun article** n'utilise (colonne « Articles ») ; sinon le bouton est grisé.

api2 (`ROLE_SUPER_ADMIN`) : `GET /admin/cms/categories/manage` (avec `articles`), `POST /admin/cms/categories`,
`PUT /admin/cms/categories/{id}`, `PUT /admin/cms/categories/order` (`ids` : toutes les catégories, dans le nouvel
ordre), `DELETE /admin/cms/categories/{id}` (409 `in_use` si utilisée). Chaque écriture est journalisée et purge le
cache d'app3. La liste simple `GET /admin/cms/categories` reste ouverte aux Rédacteurs (édition d'un article).

## 3. Pages

Comme les articles, sans catégories, signature, liens ni programmation ; avec **page parente** (liste) et slug
vérifié (réservés : FEATURE_CMS.md § 6). Liste arborescente (indentation par parent).

## 4. Médiathèque

Grille de vignettes (recherche, filtres : images / documents, album, mot clé), envoi par glisser-déposer ou
sélection (images JPEG, PNG, WebP ; documents PDF, Word, Excel, PowerPoint, OpenDocument, CSV ; 20 Mo max), fiche du
média : aperçu (icône du type pour un document), texte alternatif FR / EN (obligatoire pour une image), crédit, album,
**mots clés**, adresse affichée au-dessus du bouton « Copier l'adresse » et un clic sur l'aperçu l'agrandit en plein
écran (ADM-CMS-34), **Remplacer le fichier** (même URL), suppression (profils 1–2, refusée si le média est
utilisé). Albums : créer, renommer, choisir la couverture. Le sélecteur de médias de l'éditeur réutilise cette grille
dans une fenêtre modale.

**Mots clés (06/12/2026)** : étiquettes libres d'un média (« international », « jeunes », « arbitres », « situation
de jeu »…), saisies à l'envoi, dans la fiche et sur une sélection. Le champ propose **tous** les mots clés déjà utilisés
et ceux d'une liste de départ (international, national, régional, jeunes, féminines, arbitres, coachs, bénévoles, gardiens,
situation de jeu, table de marque, supporters) ; on peut en créer d'autres (Entrée ou virgule). Ils sont enregistrés
en minuscules, sans espaces superflus ni doublons. Ils servent à retrouver les médias, ils ne sont pas publiés. Ce
ne sont pas les « étiquettes » écartées pour les articles (FEATURE_CMS.md § 3.1).

**Recherche (06/12/2026)** : un champ « Rechercher » (nom du fichier, texte alternatif FR / EN, titre de l'album, mot
clé) et les filtres type, album, mot clé, dans la médiathèque **et** dans la fenêtre de choix d'un média (image ou
document du corps, image de une, logo d'un partenaire, document d'un lien). Chaque mot saisi doit être trouvé ; les
majuscules et les accents sont ignorés.

**Fenêtre de choix d'un média (06/12/2026)** : recherche et filtres ci-dessus, grille, et un bouton **« Envoyer des
fichiers »** qui ouvre **la même fenêtre d'envoi** que la médiathèque (album, textes alternatifs, crédit, mots clés,
réduction des photos). Un seul fichier envoyé est choisi aussitôt ; pour plusieurs, la grille est rechargée
(recherche effacée) : ils apparaissent en tête, pour qu'on en choisisse un.

**Documents dans le corps (06/12/2026)** : un document choisi dans la médiathèque devient un lien (texte = nom du
fichier, nouvel onglet). Dans l'éditeur, un lien vers un document de la médiathèque est précédé de l'icône de son
type, comme sur le site ; sa popover « Lien » rappelle le document (icône, nom) et propose **« Changer le
document »**, qui rouvre la fenêtre de choix sur les documents ; toute autre popover « Lien » propose **« Choisir dans
la médiathèque »**.

**Envoi (06/12/2026)** : déposer ou choisir un ou plusieurs fichiers ouvre la fenêtre **« Envoyer N fichiers »** :
liste des fichiers (nom, poids), **album** (par défaut l'album filtré, sinon aucun), **texte alternatif FR**
(pré-rempli avec le titre FR de l'album choisi, tant qu'il n'a pas été modifié à la main), **texte alternatif EN**
(pré-rempli de même avec le titre EN de l'album, s'il existe), **crédit**, case **« Réduire les photos trop
grandes »** (cochée). Ces valeurs s'appliquent à chaque fichier envoyé ; un fichier refusé est signalé sans bloquer
les autres.

**Réduction des photos** : une image dont le plus grand côté dépasse **2560 px** est ramenée à 2560 px (proportions
gardées) avant d'être enregistrée, à l'envoi comme au remplacement. 2560 px couvre un affichage plein écran sur un
écran haute densité ; la plus grande variante servie par le site fait 1920 px. Réencodée en JPEG qualité 88, une
photo de 2560 px pèse en général 0,5 à 2 Mo (au lieu de 4 à 12 Mo sortie d'un téléphone). La limite d'envoi reste de
20 Mo : on ne demande pas à l'utilisateur de réduire ses photos lui-même.

**Sélection multiple** : chaque vignette a une case à cocher (et « Tout sélectionner » pour la page affichée). Dès
qu'au moins un média est coché, la colonne de droite devient **« N médias sélectionnés »** : texte alternatif FR,
EN, crédit, album. Un champ dont la valeur est identique pour toute la sélection l'affiche ; sinon il est vide avec
l'indication « Valeurs multiples ». Seuls les champs modifiés sont enregistrés, sur tous les médias cochés
(`PUT /admin/cms/media/bulk`). « Désélectionner » vide la sélection.

**Suppression groupée (05/12/2026, profils 1–2)** : le panneau « N médias sélectionnés » a un bouton **« Supprimer la
sélection »** qui demande confirmation (« Supprimer N médias ? »). Les médias inutilisés sont supprimés ; un média
utilisé est gardé, comme pour la suppression d'un seul média, et le message indique combien ont été gardés. La
sélection ne garde ensuite que les médias non supprimés (`DELETE /admin/cms/media/bulk`).

**Limite d'envoi côté serveur** : api2 (FrankenPHP) doit accepter un fichier de 20 Mo, donc la configuration PHP
de son image (`upload_max_filesize`, `post_max_size`) est au moins de 20 Mo. Sans elle, PHP garde sa limite par
défaut de 2 Mo et refuse une photo de 3 Mo avec `file: too_large` (constaté le 05/12/2026).

Une image insérée dans un corps garde le lien avec sa fiche : le texte alternatif et le crédit affichés sur le site
sont ceux de la fiche **au moment de l'affichage** (FEATURE_CMS.md § 3.2). Corriger la fiche suffit ; inutile de
réinsérer l'image (ADM-CMS-18).

## 5. Menu, accueil, redirections (profil 1)

Réservés au profil 1 depuis le 06/12/2026 (profils ≤ 2 auparavant) : la structure du site public n'est plus
modifiable par le profil 2, qui garde les contenus, les suppressions et l'attribution de la capacité Rédacteur.

- **Menu** : arbre à **trois niveaux** (13/10/2026), chaque niveau distingué par un badge « Niveau n », un retrait
  et une couleur de filet ; entrées (libellés FR / EN, type de cible : page, article, adresse
  et destination, sous-menu seul ou galerie photos),
  ordre par boutons monter / descendre (accessibles au clavier) ; « Ajouter une entrée de niveau n+1 » sous chaque
  entrée des niveaux 1 et 2.
- **Accueil** : blocs (à la une, dernières actualités, bandeau d'alerte, partenaires, photo du jour) : activer,
  ordonner, configurer (articles à la une, texte et niveau de l'alerte avec dates, partenaires : nom, logo, lien ;
  la photo du jour n'a que « Affiché » : ses albums se choisissent dans Éditorial › Albums, § 4 bis). Chaque
  partenaire affiche la vignette de son logo à côté du bouton « Changer le logo » (ADM-CMS-20).
- **Redirections** : liste (de → vers, compteur), ajout, suppression ; celles de l'import WordPress y figurent.

## 4 bis. Albums (`/cms/albums`)

Entrée de menu **Éditorial › Albums**, entre Médiathèque et Formulaires (Rédacteur ou profil ≤ 2). Tableau des
albums : titre, adresse, nombre d'**images** et de **documents**, « Public », « Photo du jour ».

**Renommer un album** : le bouton crayon au bout de sa ligne ouvre une fenêtre avec le titre français (obligatoire) et
le titre anglais (facultatif) ; « Enregistrer » met à jour le tableau, la médiathèque et la galerie publique. L'adresse
de l'album ne change pas (ADM-CMS-37).

Règles
publiques : [PAGE_PHOTOS.md](public/PAGE_PHOTOS.md).

## 6. Formulaires

- **Liste** : titre, état (brouillon, ouvert, clos), inscriptions (confirmées / en attente / capacité).
- **Édition** : identité (titre FR / EN, slug, introduction riche, événement / compétition rattachés, cherchés par nom ou par code comme les liens d'un article), champs
  (type, libellés FR / EN, obligatoire, aide, options, bornes ; ordre monter / descendre), ouverture (dates,
  capacité, liste d'attente, confirmation automatique / manuelle), lien de paiement, e-mails (organisateurs,
  texte de confirmation), liste publique (colonnes publiées parmi les champs non personnels), RGPD (finalité,
  conservation), publication.
- **Inscriptions** : tableau (date, statut, réponses), changement de statut (confirmer → e-mail au déclarant,
  mettre en attente, annuler), **export** CSV / Excel, journal des e-mails du formulaire (avec renvoi d'un
  e-mail en échec).

## 7. Critères d'acceptation

- **ADM-CMS-01** — Le groupe « Éditorial » du menu Admin n'apparaît qu'avec la capacité Rédacteur ou un profil ≤ 2 ;
  Menu, Accueil, Redirections et Catégories seulement pour le profil 1 (menu, écrans et routes api2 : 403 au profil 2
  et au Rédacteur) ; la suppression définitive et la capacité Rédacteur restent aux profils ≤ 2.
- **ADM-CMS-02** — Un article ne peut être publié sans titre FR, slug valide et au moins une catégorie.
- **ADM-CMS-03** — L'éditeur produit un HTML accepté tel quel par le filtre d'api2 (aucune perte de mise en forme
  autorisée).
- **ADM-CMS-04** — La prévisualisation ouvre l'article non publié sur `beta.*` ; un article publié s'ouvre sans
  jeton.
- **ADM-CMS-05** — La case « Rédacteur du site public » de la fenêtre utilisateur attribue / retire la capacité
  (profils 1–2 seulement).
- **ADM-CMS-06** — Confirmer une inscription en attente change son statut et envoie l'e-mail au déclarant.
- **ADM-CMS-07** — L'export produit un fichier avec une ligne par inscription et une colonne par champ.
- **ADM-CMS-08** — Le menu se construit sur trois niveaux au plus, chaque niveau visuellement distinct ; tous les
  libellés de l'écran sont traduits (FR / EN).
- **ADM-CMS-09** — Quand le curseur est dans un tableau, une barre « Tableau » propose : ligne avant / après,
  colonne avant / après, supprimer la ligne, la colonne ou le tableau, fusionner / scinder les cellules, activer ou
  retirer la ligne d'en-tête. Hors d'un tableau, elle n'apparaît pas.
- **ADM-CMS-10** — Quand une image est sélectionnée, une barre « Image » propose une largeur parmi une liste fixe
  (taille d'origine, 100, 150, 200, 300, 450, 600 px). Elle s'écrit dans l'attribut `width` (entier, conservé par le
  filtre d'api2) ; « taille d'origine » le retire. La hauteur n'est jamais écrite : le rapport est conservé.
- **ADM-CMS-14** — Dans le menu du site, la cible « Sous-menu seul » crée une entrée sans destination : un simple
  libellé qui déroule les entrées du niveau suivant. Elle n'a pas de champ destination ; sans sous-entrée publiée,
  elle n'est pas publiée (api2 : `target_kind = group`, `target_ref` vide). Côté site public, elle s'affiche en
  libellé non cliquable dont le clic déroule ses sous-entrées.
- **ADM-CMS-15** — Chaque entrée du menu du site a une case « Publiée », cochée par défaut, quelle que soit la
  cible. Décochée, l'entrée et tout son sous-menu sont masqués sur le site public (`published` = 0, migration Doctrine
  `Version20261202100000`).
- **ADM-CMS-16** — La barre de l'éditeur et la barre « Tableau » proposent l'alignement du texte : gauche, centré,
  droite, justifié (`style="text-align: …"` sur les paragraphes et titres ; api2 ne conserve que ce style).
- **ADM-CMS-11** — Le bouton « Source HTML » bascule entre l'éditeur visuel et une zone de texte contenant le HTML
  du corps (adresses de médias relatives, comme stockées). **Appliquer** remplace le contenu de l'éditeur ;
  **Annuler** revient sans rien changer. Le HTML collé n'est pas fiable : le filtre d'api2 le nettoie à
  l'enregistrement (balises et attributs hors liste blanche retirés), et c'est le HTML nettoyé qui est publié.
- **ADM-CMS-12** — Les barres « Tableau » (ADM-CMS-09) et « Image » (ADM-CMS-10) s'affichent en popover à côté du
  tableau / de l'image, pas en haut de l'éditeur. La barre « Image » ajoute « Remplacer l'image » (médiathèque, la
  largeur est conservée). Dans l'éditeur, l'image sélectionnée est entourée d'un contour et les cellules d'un tableau
  ont une bordure (jamais enregistrée). Image dans une cellule : la barre « Image » l'emporte.
- **ADM-CMS-17** — **Liens.** Quand le curseur est dans un lien (clic dessus), une popover « Lien » s'affiche à côté
  avec : **Texte** du lien, **Adresse**, case **« Ouvrir dans un nouvel onglet »**, boutons **Appliquer** et **Retirer
  le lien**. Appliquer remplace le texte (s'il a changé) et l'adresse du lien entier ; une adresse vide retire le lien.
  Le bouton « Lien » de la barre ouvre le même formulaire en fenêtre (texte prérempli avec la sélection ; texte vide →
  l'adresse sert de texte). La case est **cochée par défaut** pour une adresse externe (`http(s)://…`) ou un document
  (PDF, adresse `/media/…` d'un fichier qui n'est pas une image), décochée pour une page du site, une ancre, `mailto:` ou
  `tel:` ; elle suit l'adresse saisie tant qu'elle n'a pas été changée à la main, et reprend l'état d'un lien existant.
  Cochée → `target="_blank"` (api2 ajoute `rel="noopener noreferrer"`) ; décochée → aucun `target` (un lien n'est plus
  ouvert dans un nouvel onglet sans qu'on l'ait demandé). Un document inséré depuis la médiathèque s'ouvre dans un
  nouvel onglet. Image sélectionnée : la popover « Image » l'emporte ; lien dans un tableau : la popover « Lien »
  l'emporte sur la barre « Tableau ».
- **ADM-CMS-18** — Une image insérée ou remplacée depuis la médiathèque reçoit l'adresse du média et son texte
  alternatif FR (repli, visible dans l'éditeur) ; le texte alternatif et le crédit publiés viennent de la fiche
  (CMS-16, CMS-17), sans réenregistrer l'article ou la page.
- **ADM-CMS-19** — Les écrans d'édition d'un article, d'une page, d'un formulaire et la liste des inscriptions ont
  une flèche de retour en icône (20 px, cible de 32 px, libellé accessible « Retour : {liste} ») à gauche du titre.
- **ADM-CMS-20** — Dans Accueil › Partenaires, chaque partenaire qui a un logo en montre la vignette ; choisir un
  autre logo dans la médiathèque met la vignette à jour avant l'enregistrement. `GET /admin/cms/home-blocks`
  renvoie, pour chaque partenaire, `logo` (URL de la vignette, `null` sans logo), ignoré à l'enregistrement.
- **ADM-CMS-21** — Le bloc « Photo du jour » (désactivé à sa création) n'a que « Affiché » : sa configuration est
  vide, ses albums viennent de l'écran Albums (ADM-CMS-38).
- **ADM-CMS-22** — Déposer un ou plusieurs fichiers ouvre la fenêtre d'envoi ; l'album choisi pré-remplit le
  texte alternatif FR (et EN si l'album a un titre EN) tant qu'il n'a pas été saisi ; album, textes alternatifs et
  crédit sont enregistrés sur chaque média envoyé (`POST /admin/cms/media` : `album_id`, `alt_fr`, `alt_en`,
  `credit`).
- **ADM-CMS-23** — Une image de plus de 2560 px sur son plus grand côté est enregistrée à 2560 px (proportions
  gardées), à l'envoi et au remplacement ; `resize=0` à l'envoi garde la taille d'origine. Une image plus petite
  n'est pas agrandie.
- **ADM-CMS-24** — `PUT /admin/cms/media/bulk` (`ids` + champs parmi `alt_fr`, `alt_en`, `credit`, `album_id`)
  met à jour les seuls champs présents sur tous les médias listés et renvoie `{updated: N}` ; `ids` vide →
  `ids: required`, identifiant inconnu ou plus de 200 → `ids: invalid`, album inconnu → `album_id: invalid`,
  aucun média modifié en cas d'erreur. Dans la médiathèque, la sélection multiple n'envoie que les champs modifiés.
- **ADM-CMS-25** — `DELETE /admin/cms/media/bulk` (`ids`, profils 1–2 ; profil 3 → 403) supprime les médias
  inutilisés (fichier, variantes, fiche) et garde les médias utilisés ; réponse `{deleted: N, in_use: [ids]}`.
  `ids` vide → `ids: required`, identifiant inconnu ou plus de 200 → `ids: invalid`, rien supprimé en cas d'erreur.
  Dans la médiathèque, « Supprimer la sélection » (profils 1–2 seulement) demande confirmation, puis signale les
  médias gardés car utilisés ; la sélection ne garde que ceux-ci.
- **ADM-CMS-26** — L'image api2 (`docker/config/Dockerfile.api2`) installe `php-uploads.ini`, dont
  `upload_max_filesize` et `post_max_size` sont au moins égaux à la limite d'envoi de la médiathèque (20 Mo,
  `MediaLibrary::MAX_BYTES`) : une photo de 3 Mo est acceptée (`scripts/ci/api2-php-uploads.test.mjs`).
- **ADM-CMS-27** — **Mots clés.** `POST /admin/cms/media` (`keywords[]`) et `PUT /admin/cms/media/{id}`
  (`keywords`, liste qui remplace la précédente) enregistrent les mots clés du média ; `PUT /admin/cms/media/bulk`
  accepte `keywords_add` (ajoutés à chaque média) et `keywords_remove` (retirés de chaque média). Un mot clé est
  ramené en minuscules, ses espaces réduits, les doublons et les vides retirés ; plus de 50 caractères →
  `keywords: too_long`, plus de 20 mots clés → `keywords: too_many`. La fiche d'un média renvoie `keywords` (ordre
  alphabétique). `GET /admin/cms/media/keywords` renvoie `[{keyword, count}]` : les mots clés utilisés (nombre de
  médias) et ceux de la liste de départ (0 s'ils ne sont pas utilisés), du plus utilisé au moins utilisé. Supprimer
  un média supprime ses mots clés.
- **ADM-CMS-28** — **Recherche.** `GET /admin/cms/media?q=…` ne renvoie que les médias dont le nom de fichier, un
  texte alternatif, le titre de l'album ou un mot clé contient **chaque** mot de `q` (majuscules et accents ignorés) ;
  `keyword=…` ne garde que les médias qui ont ce mot clé ; les deux se combinent avec `type` et `album`. La
  médiathèque et la fenêtre de choix d'un média ont le champ « Rechercher » et les filtres type, album, mot clé ;
  changer la recherche revient à la page 1.
- **ADM-CMS-29** — **Envoi depuis la fenêtre de choix.** Le bouton « Envoyer des fichiers » de la fenêtre de choix
  ouvre la fenêtre d'envoi de la médiathèque (même composant : album, textes alternatifs, crédit, mots clés,
  réduction). Un seul fichier envoyé est choisi directement ; plusieurs → la grille est rechargée, recherche et
  filtres effacés (le type imposé par l'appelant reste).
- **ADM-CMS-30** — **Types de documents.** Sont acceptés, d'après leur contenu réel : PDF, Word (`doc`, `docx`),
  Excel (`xls`, `xlsx`), PowerPoint (`ppt`, `pptx`), OpenDocument (`odt`, `ods`, `odp`) et CSV. L'extension du nom
  d'origine est gardée si elle correspond au contenu (un fichier Office ancien est reconnu par son extension) ; le
  type enregistré (`mime`) est celui de l'extension. Un autre fichier (archive ZIP, HTML, SVG, exécutable…) →
  `file: type`.
- **ADM-CMS-31** — **Lien vers un document.** Quand le curseur est dans un lien vers un document de la médiathèque
  (`/media/…` qui n'est pas une image), la popover « Lien » affiche l'icône et le nom du fichier et un bouton
  « Changer le document » (fenêtre de choix filtrée sur les documents) ; pour un autre lien, et dans la fenêtre
  « Lien » de la barre, le bouton s'appelle « Choisir dans la médiathèque » (tous types). Choisir un média remplace
  l'adresse du lien entier par celle du média et coche « nouvel onglet » ; le texte du lien devient le nom du fichier
  s'il était vide ou égal au nom de l'ancien fichier, sinon il est gardé.
- **ADM-CMS-32** — **Icône du type de document.** Dans l'éditeur comme sur le site (CNT-11), un lien dont l'adresse
  se termine par `.pdf`, `.doc`, `.docx`, `.odt`, `.xls`, `.xlsx`, `.ods`, `.csv`, `.ppt`, `.pptx` ou `.odp`
  (majuscules ignorées, `?…` permis) est précédé d'une icône : pastille de la couleur de sa famille, PDF (rouge), texte
  (bleu), tableur (vert), présentation (orange), qui porte l'extension en majuscules. Les vignettes de document de la
  médiathèque et de la fenêtre de choix montrent la même icône. Une seule feuille de style,
  `kpi-layer/app/assets/css/document-links.css`, copiée telle quelle dans app4 (test d'identité). Le libellé « (PDF) » ajouté après le lien disparaît. L'icône est
  décorative : le texte du lien suffit (pas de texte ajouté pour les lecteurs d'écran).
- **ADM-CMS-33** — **Catégories (profil 1).** Le menu Éditorial montre « Catégories » au seul profil 1 ; l'écran et
  les routes d'écriture répondent 403 aux autres (profil 2 et Rédacteur compris). Ajouter « Jeunes & Espoirs » sans
  adresse crée `jeunes-espoirs` en dernière position, visible aussitôt dans `GET /news/categories` ; une adresse déjà
  prise → `slug: taken`, mal formée → `slug: invalid`, libellé FR vide → `label_fr: required`. Modifier une catégorie
  change ses libellés, jamais son adresse. L'ordre s'envoie en entier (une liste incomplète → `ids: invalid`). Une
  catégorie utilisée par un article ne se supprime pas (409 `in_use`, bouton grisé) ; une catégorie libre, si.
- **ADM-CMS-34** — **Fiche d'un média.** Au choix d'un média, son adresse (`/media/…`, sans `?v=`) s'affiche
  au-dessus du bouton « Copier l'adresse ». Un clic sur l'aperçu d'une image l'affiche en plein écran sur fond
  sombre ; un clic ou `Échap` le referme.
- **ADM-CMS-35** — **Panneau latéral des éditeurs (06/12/2026).** Dans l'édition d'un article, d'une page et d'un
  formulaire, les boutons d'action (article et page : Prévisualiser, Enregistrer, Publier / Dépublier ; formulaire :
  Inscriptions, Voir, Enregistrer) sont en tête de la colonne de droite, au-dessus de « Dernière modification », et non
  plus dans l'en-tête. Sur grand écran, toute la colonne reste visible quand le contenu défile (collée sous l'en-tête
  d'administration ; elle défile seule si elle dépasse la hauteur de la fenêtre). Le formulaire gagne cette colonne
  (boutons, dernière modification, Supprimer) ; ses sections restent dans la colonne principale.
- **ADM-CMS-36** — **Envoi en masse.** Un utilisateur peut envoyer jusqu'à 1 000 fichiers par heure dans la
  médiathèque (`POST /admin/cms/media`) ; au-delà, api2 répond 429 avec `Retry-After`. Le plafond ne vise que les
  abus : déposer plusieurs albums de suite ne le déclenche pas.
- **ADM-CMS-13** — La colonne de droite des articles, des pages et la tête des formulaires indiquent la date et
  l'auteur (nom, sinon code) de la dernière modification (`updated_by_name`, api2) ; les articles y ajoutent la date
  de publication quand elle existe. Les pages et formulaires n'ont pas de date de publication en base.
- **ADM-CMS-36** — `GET /admin/cms/albums` donne pour chaque album `image_count`, `document_count`, `is_public`
  (faux à la création) et `in_photo_of_day` ; l'écran les affiche.
- **ADM-CMS-37** — Renommer (titre FR obligatoire, EN facultatif) ne change ni l'adresse ni la couverture de
  l'album.
- **ADM-CMS-38** — `PUT /admin/cms/albums/{id}/publication` (`is_public`, `in_photo_of_day`) : rendre public est
  ouvert au Rédacteur ; changer `in_photo_of_day` est réservé aux profils 1–2 (403 sinon) et exige un album public
  (`in_photo_of_day: not_public`) ; rendre privé retire de la photo du jour. L'interrupteur « Photo du jour » est
  inactif pour un album privé ou un utilisateur qui ne peut pas le changer.
- **ADM-CMS-39** — La cible de menu « Galerie photos » (`target_kind: photos`) n'a pas de destination.
- **ADM-CMS-40** — Le filtre « Album » (médiathèque et fenêtre de choix d'un média) affiche le **nom complet** de chaque
  album et son nombre d'éléments : la liste et le champ s'élargissent, un nom très long passe à la ligne, rien n'est
  tronqué.
- **ADM-CMS-41** — À l'envoi, dans la fiche et sur une sélection, le champ des mots clés propose en un clic **tous** les
  mots clés connus non encore choisis (la liste défile si elle est longue).
