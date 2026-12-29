# Copie en masse de compétitions entre saisons

Duplique plusieurs compétitions d'une saison vers une autre, avec leurs journées et, en option, les matchs des
compétitions à phases (CP). Réservé au **profil 1**.

> Ne pas confondre avec **Compétitions › Copier une structure** (journées + matchs d'une compétition vers une
> compétition existante) : voir [PAGE_COPIE_COMPETITION.md](../specs/PAGE_COPIE_COMPETITION.md).

Le comportement décrit ici est vérifié par `sources/api2/tests/Integration/AdminSeasonCopyCompetitionsTest.php`.

## Utilisation

1. **Opérations › Compétitions › Copier les compétitions**.
2. Choisir la saison source puis la saison cible (différente).
3. Cocher les compétitions (une case par compétition ou par section, ou « tout sélectionner »).
4. Cocher ou non **Copier les matchs (compétitions CP)** — décochée par défaut.
5. Cliquer sur **Copier les compétitions**, puis confirmer.

Le message final donne le nombre de compétitions, de journées et de matchs créés. Une compétition déjà présente dans
la saison cible est ignorée (et n'est pas modifiée) : son code est signalé dans un avertissement.

## Journées et matchs selon le type

| Type de compétition | Case décochée | Case cochée |
|---|---|---|
| CP (phases) | **une seule** journée/phase, aucun match | toutes les journées/phases et leurs matchs |
| Autres (CHPT, etc.) | toutes les journées, aucun match | toutes les journées, **aucun match** |

Avec la case décochée, la journée CP conservée est la première dans le temps (date de début, puis niveau).

## Compétition

| Copié | Remis à zéro |
|---|---|
| Code, libellé, sous-titres, niveau | Statut → `ATT` |
| Groupe, ordre dans le groupe, tour | Verrou → `N` |
| Type de classement, goal-average, points, mode de calcul et de publication du calcul | Publication → non publiée |
| Qualifiés, éliminés | **Nombre d'équipes → 0** |
| Âges, sexe | Commentaires privés → vides |
| Liens web, bandeau, logo, sponsor et leurs cases d'activation | Dates et auteurs du calcul et de la publication |
| Options « toutes saisons », « tout le groupe », titre actif, KPI/FFCK | |
| Paramètres MULTI (grille de points, compétitions sources, type de structure) | |

Les images ne sont pas dupliquées : la copie pointe sur les mêmes fichiers que la saison source (dont le nom peut
contenir l'ancienne saison).

## Journées / phases

| Copié | Vidé ou réinitialisé |
|---|---|
| Nom, libellé, affichage au calendrier public | Lieu, département, plan d'eau |
| Phase, niveau, étape, type, nombre d'équipes, état | Organisateur (club et adresse) |
| Dates de début et de fin, **décalées** (voir plus bas) | Responsable inscriptions (et adresse), responsable R1 |
| | Délégué, chef arbitre, représentant des athlètes, arbitres de la journée |
| | Publication → non publiée, validation → non, consolidation → aucune |

## Matchs (CP, case cochée)

| Copié | Vidé ou réinitialisé |
|---|---|
| Libellé (encodage, ex. `[T1/T2]`), type | Équipes, couleurs, scores, coefficients (→ 1) |
| Date (**décalée**), heure de début | Heure de fin, statut (→ `ATT`) |
| Terrain, numéro d'ordre, période | Arbitres, table de marque, juges de ligne, commentaires |
| | Publication, validation, « imprimé » |

## Jamais copié

- Équipes engagées, poules et tirages, compositions (joueurs)
- Classements, événements de match, rapports
- Rattachement des journées aux événements
- Désignations (RC, R1, délégué…) : les RC se copient à part avec **Copier les RC**

## Décalage des dates

Chaque date de journée et de match est avancée du nombre d'années entre les deux saisons, puis ramenée au **même jour
de la semaine** (3 jours au plus d'écart). Exemple : samedi 5 avril 2025 → samedi 4 avril 2026. Les heures ne
changent pas ; une date vide reste vide.

## Après la copie

1. Inscrire les équipes (le nombre d'équipes est à 0).
2. Vérifier les dates, puis compléter lieux, organisateurs et officiels.
3. Vérifier logos et bandeaux.
4. Publier.
