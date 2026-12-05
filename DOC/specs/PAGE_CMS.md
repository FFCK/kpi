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
| `/cms/menu` | Menu « Le kayak-polo » | ≤ 2 |
| `/cms/home` | Blocs d'accueil | ≤ 2 |
| `/cms/redirects` | Redirections 301 | ≤ 2 |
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
    compétitions / événements / clubs (autocomplétions existantes d'app4), SEO (titre, description, aperçu) ;
  - actions : Enregistrer, Publier / Dépublier, **Prévisualiser** (ouvre `beta.*/news/{slug}?preview=…` dans un
    nouvel onglet), Archiver ; profils 1–2 : Supprimer.
  - brouillon local : sauvegarde automatique dans le navigateur toutes les 30 s, proposée à la réouverture.
- Erreurs de validation affichées sous les champs (slug déjà pris, catégorie manquante à la publication…).
- En tête de page, une **flèche de retour** (icône seule, 20 px, même bouton que l'en-tête des pages d'administration)
  à gauche du titre ramène à la liste (ADM-CMS-19).

## 3. Pages

Comme les articles, sans catégories, signature, liens ni programmation ; avec **page parente** (liste) et slug
vérifié (réservés : FEATURE_CMS.md § 6). Liste arborescente (indentation par parent).

## 4. Médiathèque

Grille de vignettes (filtre : images / PDF / album), envoi par glisser-déposer ou sélection (JPEG, PNG, WebP, PDF,
20 Mo max), fiche du média : aperçu, texte alternatif FR / EN (obligatoire pour une image), crédit, album, URL à
copier, **Remplacer le fichier** (même URL), suppression (profils 1–2, refusée si le média est utilisé).
Albums : créer, renommer, choisir la couverture. Le sélecteur de médias de l'éditeur réutilise cette grille dans
une fenêtre modale.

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

Une image insérée dans un corps garde le lien avec sa fiche : le texte alternatif et le crédit affichés sur le site
sont ceux de la fiche **au moment de l'affichage** (FEATURE_CMS.md § 3.2). Corriger la fiche suffit ; inutile de
réinsérer l'image (ADM-CMS-18).

## 5. Menu, accueil, redirections (profils ≤ 2)

- **Menu** : arbre à **trois niveaux** (13/10/2026), chaque niveau distingué par un badge « Niveau n », un retrait
  et une couleur de filet ; entrées (libellés FR / EN, type de cible : page, article ou adresse, et destination),
  ordre par boutons monter / descendre (accessibles au clavier) ; « Ajouter une entrée de niveau n+1 » sous chaque
  entrée des niveaux 1 et 2.
- **Accueil** : blocs (à la une, dernières actualités, bandeau d'alerte, partenaires, photo du jour) : activer,
  ordonner, configurer (articles à la une, texte et niveau de l'alerte avec dates, partenaires : nom, logo, lien ;
  photo du jour : albums utilisés). Chaque partenaire affiche la vignette de son logo à côté du bouton « Changer le
  logo » (ADM-CMS-20). Le bloc « Photo du jour » propose les albums de la médiathèque (titre et nombre de médias)
  en choix multiple (ADM-CMS-21).
- **Redirections** : liste (de → vers, compteur), ajout, suppression ; celles de l'import WordPress y figurent.

## 6. Formulaires

- **Liste** : titre, état (brouillon, ouvert, clos), inscriptions (confirmées / en attente / capacité).
- **Édition** : identité (titre FR / EN, slug, introduction riche, événement / compétition rattachés), champs
  (type, libellés FR / EN, obligatoire, aide, options, bornes ; ordre monter / descendre), ouverture (dates,
  capacité, liste d'attente, confirmation automatique / manuelle), lien de paiement, e-mails (organisateurs,
  texte de confirmation), liste publique (colonnes publiées parmi les champs non personnels), RGPD (finalité,
  conservation), publication.
- **Inscriptions** : tableau (date, statut, réponses), changement de statut (confirmer → e-mail au déclarant,
  mettre en attente, annuler), **export** CSV / Excel, journal des e-mails du formulaire (avec renvoi d'un
  e-mail en échec).

## 7. Critères d'acceptation

- **ADM-CMS-01** — Le groupe « Éditorial » du menu Admin n'apparaît qu'avec la capacité Rédacteur ou un profil ≤ 2 ;
  Menu, Accueil et Redirections seulement pour les profils ≤ 2.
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
- **ADM-CMS-21** — Le bloc « Photo du jour » (désactivé à sa création) enregistre la liste des albums choisis
  (`config.albums`, identifiants) ; un album inconnu est refusé (`blocks.{n}.albums` → `invalid`).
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
- **ADM-CMS-13** — La colonne de droite des articles, des pages et la tête des formulaires indiquent la date et
  l'auteur (nom, sinon code) de la dernière modification (`updated_by_name`, api2) ; les articles y ajoutent la date
  de publication quand elle existe. Les pages et formulaires n'ont pas de date de publication en base.