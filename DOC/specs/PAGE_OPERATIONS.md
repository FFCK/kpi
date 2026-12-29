# Spécification - Page Opérations

## Statut : ✅ IMPLÉMENTÉ (2026-02-01)

## 1. Vue d'ensemble

Page d'administration système regroupant les opérations sensibles réservées au profil Super Admin (= 1). Cette page permet la gestion des saisons, la fusion de données, les imports/exports et diverses opérations de maintenance.

**Route** : `/operations`

**Accès** : Profil = 1 (Super Admin uniquement)

**Source PHP** : `sources/admin/GestionOperations.php`

**Implémentation Nuxt** : `sources/app4/pages/operations/index.vue`

---

## 2. Fonctionnalités

### Colonne gauche (Operations sur les données)

| # | Fonctionnalité | Profil | Évaluation | Décision |
|---|----------------|--------|------------|----------|
| 1 | Upload d'images (5 types) | = 1 | Essentielle | ✅ Conserver |
| 2 | Renommer une image | = 1 | Essentielle | ✅ Conserver |
| 3 | Fusionner des licenciés | = 1 | Essentielle | ✅ Conserver |
| 4 | Fusion automatique licenciés non fédéraux | = 1 | Utile | ✅ Conserver |
| 5 | Renommer une équipe | = 1 | Essentielle | ✅ Conserver |
| 6 | Fusionner deux équipes | = 1 | Essentielle | ✅ Conserver |
| 7 | Changer une équipe de club | = 1 | Essentielle | ✅ Conserver |
| 8 | Changer un code compétition | = 1 | Essentielle | ✅ Conserver |
| 9 | Export événement (ZIP) | = 1 | Essentielle | ✅ Conserver |
| 10 | Import événement (ZIP) | = 1 | Essentielle | ✅ Conserver |

### Colonne droite (Administration système)

| # | Fonctionnalité | Profil | Évaluation | Décision |
|---|----------------|--------|------------|----------|
| 11 | TV control panel | = 1 | Lien externe | 🔧 Déplacer |
| 12 | Worker Management | = 1 | Lien externe | 🔧 Déplacer |
| 13 | Gestion des groupes | = 1 | Lien externe | 🔧 Déplacer |
| 14 | Mise à jour licenciés (PCE) | = 1 | Essentielle | ✅ Conserver |
| 15 | Purge fichiers cache | = 1 | Essentielle | ✅ Conserver |
| 15b | État PDF des règles métier | = 1 | Nouveau (#423) | ✅ Onglet Système |
| 16 | Changer saison active | ≤ 2 | Essentielle | ✅ Conserver |
| 17 | Ajouter une saison | ≤ 2 | Essentielle | ✅ Conserver |
| 18 | Copier les RC | ≤ 2 | Utile | ✅ Conserver |
| 19 | Copier des compétitions | = 1 | Essentielle | ✅ Conserver |
| 20 | Verrou saisons précédentes | ≤ 2 | Essentielle | ✅ Conserver |
| 21 | Documentation (lien) | Tous | Lien externe | 🔧 Déplacer vers menu |
| 22 | API v2 (lien) | Tous | Lien externe | 🔧 Déplacer vers menu |
| 23 | Imports SDP ICF | = 1 | Spécifique ICF | ✅ Conserver |
| 24 | Tester un autre profil | = 1 | Debug | ✅ Conserver |

---

## Détail des fonctionnalités

### 1. Upload d'images

**Types d'images supportés:**

| Type | Format | Dimensions max | Chemin destination |
|------|--------|----------------|-------------------|
| Logo compétition | JPG | 1000x1000 | `img/Competition/L-{CODE}-{SAISON}.jpg` |
| Bandeau compétition | JPG | 2480x250 | `img/Competition/B-{CODE}-{SAISON}.jpg` |
| Sponsor compétition | JPG | 2480x250 | `img/Competition/S-{CODE}-{SAISON}.jpg` |
| Logo club | PNG | 200x200 | `img/KIP/logo/{NUMERO}-logo.png` |
| Logo nation | PNG | 200x200 | `img/Nations/{CODE}.png` |

**Champs:**
- Type d'image (select)
- Code compétition + Saison (si type compétition)
- Numéro club (si type club)
- Code nation (si type nation)
- Fichier image (file input)

**Validation:**
- Vérification du format (JPG/PNG selon type)
- Vérification des dimensions maximales
- Prévisualisation du nom de fichier généré

---

### 2. Renommer une image

**Champs:**
- Type d'image (select)
- Nom fichier actuel (text + extension)
- Nouveau nom (text sans extension)

**Comportement:**
- L'extension est automatiquement conservée
- Prévisualisation du nouveau nom complet

---

### 3. Fusionner des licenciés

**Description:** Fusionne deux licenciés en transférant toutes les données du licencié source vers le licencié cible.

**Champs:**
- Source (sera supprimé) - Autocomplete joueur
- Cible (sera conservé) - Autocomplete joueur

**Tables impactées:**
| Table | Action |
|-------|--------|
| `kp_match_detail` | UPDATE Competiteur source → cible |
| `kp_match_joueur` | DELETE doublons + UPDATE Matric source → cible |
| `kp_scrutineering` | Fusion avec priorité aux données existantes cible |
| `kp_competition_equipe_joueur` | DELETE source (après fusion scrutineering) |
| `kp_licence` | DELETE source |

**Transaction:** Oui (rollback si erreur)

---

### 4. Fusion automatique licenciés non fédéraux

**Description:** Fusionne automatiquement les licenciés ayant un numéro > 2 000 000 (non fédéraux) avec les mêmes Nom, Prénom et Club.

**Critères de sélection du licencié conservé:**
1. Numéro ICF renseigné (priorité)
2. Date de naissance valide
3. Qualification d'arbitre
4. Saison la plus récente

**Affichage:** Liste des fusions effectuées avec détails

---

### 5. Renommer une équipe

**Champs:**
- Source (ancien nom) - Autocomplete équipe (retourne ID)
- Cible (nouveau nom) - Texte libre

**Tables impactées:**
- `kp_competition_equipe` : UPDATE Libelle

---

### 6. Fusionner deux équipes

**Description:** Fusionne deux équipes en transférant toutes les données.

**Champs:**
- Source (sera supprimé) - Autocomplete équipe
- Cible (sera conservé) - Autocomplete équipe

**Tables impactées:**
| Table | Action |
|-------|--------|
| `kp_match` | UPDATE Id_equipeA/B source → cible |
| `kp_match_joueur` | UPDATE via matchs concernés |
| `kp_competition_equipe_joueur` | Transfert vers équipe cible |
| `kp_competition_equipe` | DELETE source |

**Recherche de doublons (aide à la fusion)** — `GET /admin/operations/teams/duplicates?kind=same_club|other_club` (profil 1) :
- Critères d'acceptation : (1) deux équipes de même nom (casse, accents et ponctuation ignorés) forment un groupe ;
  (2) groupe `same_club` si toutes ont le même club, sinon `other_club` ; (3) un nom unique ne produit aucun groupe ;
  (4) dans un groupe, l'équipe la plus engagée en compétition est listée en premier ; (5) `kind` invalide → 400.
- UI : onglet « Fusionner des équipes », bloc « Doublons probables » ; le bouton « Conserver #A ← #B » pré-remplit
  source/cible et ouvre la confirmation de fusion.
- Tests : `tests/Unit/Service/TeamDuplicateGrouperTest.php`.

**Équipes sans engagement (nettoyage)** — `GET /admin/operations/teams/unengaged`, `POST /admin/operations/teams/bulk-delete`
`{teamIds:[…]}` (profil 1) :
- Critères d'acceptation : (1) la liste ne contient que des équipes absentes de `kp_competition_equipe` ;
  (2) un nom de place de tableau (« (1er Poule A) », « 2eme Poule B », « Vainqueur match 41 ») est marqué
  `placeholder` et listé en premier ; (2 bis) un nom qui commence par un code club (« 3512 - Acigné VII »,
  « 44CD - … », « CR04 … ») est marqué `clubCodeInName` (résidu d'import, souvent un doublon) ; (3) la suppression en lot est refusée en bloc (400, rien supprimé) si une
  des équipes a un engagement ; (4) sélection vide → 400.
- Pourquoi c'est sûr : `kp_equipe.Numero` n'est référencé par clé étrangère que par `kp_competition_equipe` ;
  matchs, joueurs et contrôles pointent vers `kp_competition_equipe.Id`.
- UI : sous-onglet « Équipes sans engagement » (filtre Noms fictifs (défaut) / Code club dans le nom / Toutes, badges par ligne, sélection,
  suppression avec confirmation).
- Tests : `PlaceholderTeamNameTest`, `ClubCodeInTeamNameTest` (unit), `AdminTeamsBulkDeleteTest` (integration).

---

### 7. Changer une équipe de club

**Champs:**
- Équipe - Autocomplete équipe
- Club cible - Autocomplete club

**Tables impactées:**
- `kp_competition_equipe` : UPDATE Code_club

---

### 8. Changer un code compétition

**Description:** Change un code compétition (ou club, ou sous-code).

**Champs:**
- Code recherché (avec autocomplete)
- Code cible
- Code à changer (readonly, rempli par recherche)
- Checkbox "Existe déjà"
- Checkbox "Toutes saisons"

**Modes:**
1. **Code compétition** : Change dans toutes les tables liées
2. **Code club** : Change dans `kp_competition_equipe`
3. **Sous-code compétition** : Change le sous-code uniquement

**Tables impactées (mode compétition):**
| Table | Champ(s) |
|-------|----------|
| `kp_competition` | Code |
| `kp_journee` | Code_competition |
| `kp_competition_equipe` | Code_competition |
| `kp_classement` | Code_competition |
| `kp_rc` | Code_competition |
| `kp_calendrier` | Code_competition |

---

### 9. Export événement

**Champs:**
- Événement (select liste événements)

**Sortie:** Fichier ZIP contenant:
- `evenement.json` : Données de l'événement
- `journees.json` : Journées associées
- `matchs.json` : Matchs des journées
- `equipes.json` : Équipes des matchs
- `joueurs.json` : Joueurs des équipes
- `details.json` : Détails des matchs (buts, cartons)

---

### 10. Import événement

**Champs:**
- Événement cible (select)
- Fichier JSON (upload)

**Comportement:**
- Importe les données d'un export dans l'événement sélectionné
- Met à jour les données existantes ou crée les nouvelles

---

### 14. Mise à jour licenciés (PCE)

**Description:** Import automatique des licenciés depuis la base fédérale FFCK (fichier PCE).

**Actions:**
- Télécharge le fichier PCE du serveur fédéral
- Parse et met à jour la table `kp_licence`
- Affiche le compte-rendu (créations, mises à jour, erreurs)

---

### 15. Purge fichiers cache

**Description:** Supprime les fichiers de cache obsolètes.

**Règles de suppression:**
- Fichiers match : > 1 an
- Fichiers événement : > 2 ans

**Dossiers concernés:**
- `cache/match/`
- `cache/event/`

---

### 15b. État PDF des règles métier

**Description:** onglet Système, profil 1 : choisir une saison et un catalogue (ou tous, avec sommaire), puis ouvrir
le PDF `rules-catalog` des valeurs des catalogues de règles d'api2. Spec :
[FEATURE_RULES_CATALOG_PDF.md](FEATURE_RULES_CATALOG_PDF.md).

---

### 16. Changer saison active

**Champs:**
- Saison active (select toutes saisons)

**Action:**
- Met à jour `kp_saison.Etat` (A = Active, I = Inactive)
- Une seule saison peut être active

---

### 17. Ajouter une saison

**Champs:**
- Code saison (ex: 2026)
- Début National (date)
- Fin National (date)
- Début International (date)
- Fin International (date)

**Action:**
- INSERT dans `kp_saison` avec Etat = 'I'

---

### 18. Copier les RC (Responsables Compétition)

**Champs:**
- Saison source (select)
- Saison cible (select)

**Action:**
- Copie tous les enregistrements `kp_rc` de la saison source vers la cible
- Ignore les doublons existants

---

### 19. Copier des compétitions

**Champs:**
- Saison source (select, charge dynamiquement les compétitions)
- Saison cible (select)
- Compétitions à copier (multi-select)
- Checkbox "Copier les matchs des compétitions CP"

**Critères d'acceptation :**

| # | Critère |
|---|---------|
| CPY-1 | Un clic sur « Copier les compétitions » ouvre une confirmation (saisons, nombre de compétitions, avec ou sans matchs) ; rien n'est copié avant validation. |
| CPY-2 | Le résultat indique les compétitions copiées, les journées et les matchs créés, et liste les codes ignorés (notification d'avertissement s'il y en a). |
| CPY-3 | Une journée masquée du calendrier public à la source (`Public_prin`, `Public_sec`) le reste dans la copie. |
| CPY-4 | CP sans les matchs : la journée copiée est la première dans le temps (date de début, puis niveau ; les journées sans date en dernier). |
| CPY-5 | Une saison source ou cible inexistante est refusée (400) et rien n'est écrit. |
| CPY-6 | Le détail renvoyé pour chaque compétition donne ses propres nombres de journées et de matchs. |

**Données copiées:** détail colonne par colonne dans
[BULK_COMPETITION_COPY.md](../user/BULK_COMPETITION_COPY.md), vérifié par `AdminSeasonCopyCompetitionsTest`.

| Élément | Copié | Notes |
|---------|-------|-------|
| Compétition | ✅ | Statut ATT, non publique, nombre d'équipes à 0 |
| Journées | ✅ | Dates décalées au même jour de semaine, lieu et officiels vidés ; CP sans matchs : une seule journée |
| Matchs (CP) | ✅/❌ | Si case cochée, sans équipes/scores/arbitres ; jamais pour les autres types |
| Équipes, joueurs, désignations, liens événement | ❌ | Non copiés |

---

### 20. Verrou saisons précédentes

**Description:** Active/désactive le verrouillage des inscriptions sur les saisons précédentes.

**État session:** `$_SESSION['AuthSaison']` (O = Ouvert, vide = Verrouillé)

---

### 24. Tester un autre profil

**Description:** Permet au Super Admin de simuler un autre profil utilisateur pour tester les permissions.

**Profils disponibles:**
| Niveau | Description |
|--------|-------------|
| 1 | Webmaster / Président |
| 2 | Bureau |
| 3 | Resp. Compétition |
| 4 | Responsable de poule |
| 5 | Délégué fédéral |
| 6 | Organisateur Journée |
| 7 | Resp. Club / Équipe |
| 8 | Consultation simple |
| 9 | Table de Marque |
| 10 | Non utilisé |

---

## Recommandations pour migration Nuxt

### Architecture proposée

L'interface étant très dense, la migration vers Nuxt devrait organiser les fonctionnalités en **onglets ou sections collapsables** :

```
┌─────────────────────────────────────────────────────────────────────┐
│  Opérations Système                                          [=1]  │
├─────────────────────────────────────────────────────────────────────┤
│  [Images] [Licenciés] [Équipes] [Codes] [Import/Export] [Système]  │
├─────────────────────────────────────────────────────────────────────┤
│                                                                     │
│  Onglet actif: Licenciés                                           │
│  ┌─────────────────────────────────────────────────────────────┐   │
│  │  Fusionner des licenciés                                    │   │
│  │  ────────────────────────────────────────────────────────   │   │
│  │  Source:  [________________] 🔍                             │   │
│  │  Cible:   [________________] 🔍                             │   │
│  │                                                             │   │
│  │  [Fusionner]                                                │   │
│  └─────────────────────────────────────────────────────────────┘   │
│  ┌─────────────────────────────────────────────────────────────┐   │
│  │  Fusion automatique (licenciés non fédéraux)                │   │
│  │  ────────────────────────────────────────────────────────   │   │
│  │  ⚠️ Fusionne automatiquement les doublons > 2M              │   │
│  │  [Lancer la fusion automatique]                             │   │
│  └─────────────────────────────────────────────────────────────┘   │
│                                                                     │
└─────────────────────────────────────────────────────────────────────┘
```

### Onglets suggérés

| Onglet | Fonctionnalités |
|--------|-----------------|
| **Images** | Upload d'images, Renommer image |
| **Licenciés** | Fusion manuelle, Fusion automatique, Import PCE |
| **Équipes** | Renommer, Fusionner, Déplacer |
| **Codes** | Changer code compétition/club |
| **Import/Export** | Export/Import événement, Imports ICF |
| **Saisons** | Saison active, Ajouter saison, Copier RC, Copier compétitions |
| **Système** | Purge cache, Verrou saisons, Test profil |

### Endpoints API2 à créer

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| POST | `/admin/operations/images/upload` | Upload image |
| POST | `/admin/operations/images/rename` | Renommer image |
| POST | `/admin/operations/players/merge` | Fusionner licenciés |
| POST | `/admin/operations/players/auto-merge` | Fusion automatique |
| POST | `/admin/operations/teams/rename` | Renommer équipe |
| POST | `/admin/operations/teams/merge` | Fusionner équipes |
| POST | `/admin/operations/teams/move` | Déplacer équipe |
| POST | `/admin/operations/codes/change` | Changer code |
| GET | `/admin/operations/events/{id}/export` | Export événement |
| POST | `/admin/operations/events/{id}/import` | Import événement |
| POST | `/admin/operations/licenses/import-pce` | Import PCE |
| POST | `/admin/operations/cache/purge` | Purge cache |
| GET | `/admin/operations/seasons` | Liste saisons |
| POST | `/admin/operations/seasons` | Ajouter saison |
| PATCH | `/admin/operations/seasons/{code}/activate` | Activer saison |
| POST | `/admin/operations/seasons/copy-rc` | Copier RC |
| POST | `/admin/operations/seasons/copy-competitions` | Copier compétitions |
| POST | `/admin/operations/seasons/toggle-lock` | Verrou saisons |
| GET | `/admin/operations/competitions` | Liste compétitions par saison |

### Améliorations UX prévues

| # | Amélioration | Description |
|---|--------------|-------------|
| 1 | Onglets | Organisation en onglets pour réduire la densité |
| 2 | Confirmations | Modal de confirmation pour toutes les opérations destructives |
| 3 | Prévisualisations | Aperçu des données avant fusion/modification |
| 4 | Progress bar | Barre de progression pour les opérations longues |
| 5 | Logs détaillés | Affichage structuré des résultats (accordéon) |
| 6 | Validation temps réel | Vérification des champs avant soumission |
| 7 | Autocomplete amélioré | Recherche plus performante avec debounce |
| 8 | Responsive | Interface adaptée mobile/tablet |

---

## Statut d'implémentation

**Ordre de migration app4:**
1. ✅ GestionEvenement (terminé)
2. ✅ GestionDoc (terminé)
3. ✅ GestionStats (terminé)
4. ✅ **GestionOperations** (terminé - 2026-02-01)

---

## Dépendances

### Bibliothèques PHP utilisées
- `pclzip.lib.php` : Création/extraction ZIP
- Autocomplete jQuery : Recherche joueurs/équipes/clubs

### Tables principales
- `kp_licence` : Licenciés
- `kp_competition_equipe` : Équipes
- `kp_competition_equipe_joueur` : Joueurs par équipe
- `kp_match` : Matchs
- `kp_match_joueur` : Compositions
- `kp_match_detail` : Buts/cartons
- `kp_scrutineering` : Contrôle matériel
- `kp_saison` : Saisons
- `kp_competition` : Compétitions
- `kp_journee` : Journées
- `kp_rc` : Responsables compétition
- `kp_evenement` : Événements

---

**Document créé le**: 29 janvier 2026
**Dernière mise à jour**: 01 février 2026
**Auteur**: Claude Code
