<?php

namespace App\Service;

use App\Gameday\GamedayCreator;
use Doctrine\DBAL\Connection;

/**
 * Season Operations Service
 *
 * Handles season management operations including add, activate, copy RC and copy competitions.
 */
class SeasonOperationsService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly GamedayCreator $gamedayCreator,
    ) {
    }

    /**
     * List all seasons
     */
    public function listSeasons(): array
    {
        $sql = "SELECT Code, Etat, Nat_debut, Nat_fin, Inter_debut, Inter_fin
                FROM kp_saison
                WHERE Code > '1900'
                ORDER BY Code DESC";

        $stmt = $this->connection->prepare($sql);
        $result = $stmt->executeQuery();

        return array_map(function ($row) {
            return [
                'code' => $row['Code'],
                'active' => $row['Etat'] === 'A',
                'natDebut' => $row['Nat_debut'],
                'natFin' => $row['Nat_fin'],
                'interDebut' => $row['Inter_debut'],
                'interFin' => $row['Inter_fin'],
            ];
        }, $result->fetchAllAssociative());
    }

    /**
     * Get active season code
     */
    public function getActiveSeason(): ?string
    {
        $sql = "SELECT Code FROM kp_saison WHERE Etat = 'A' LIMIT 1";
        $stmt = $this->connection->prepare($sql);
        $result = $stmt->executeQuery();
        return $result->fetchOne() ?: null;
    }

    /**
     * Add a new season
     */
    public function addSeason(string $code, ?string $natDebut, ?string $natFin, ?string $interDebut, ?string $interFin): void
    {
        // Check if season already exists
        $sql = "SELECT COUNT(*) FROM kp_saison WHERE Code = ?";
        $stmt = $this->connection->prepare($sql);
        $result = $stmt->executeQuery([$code]);

        if ((int) $result->fetchOne() > 0) {
            throw new \Exception("Season $code already exists");
        }

        $sql = "INSERT INTO kp_saison (Code, Etat, Nat_debut, Nat_fin, Inter_debut, Inter_fin)
                VALUES (?, 'I', ?, ?, ?, ?)";

        $stmt = $this->connection->prepare($sql);
        $stmt->executeStatement([$code, $natDebut, $natFin, $interDebut, $interFin]);
    }

    /**
     * Update a season's date fields
     */
    public function updateSeason(string $code, ?string $natDebut, ?string $natFin, ?string $interDebut, ?string $interFin): void
    {
        $sql = "SELECT COUNT(*) FROM kp_saison WHERE Code = ?";
        $stmt = $this->connection->prepare($sql);
        $result = $stmt->executeQuery([$code]);

        if ((int) $result->fetchOne() === 0) {
            throw new \Exception("Season $code not found");
        }

        $sql = "UPDATE kp_saison SET Nat_debut = ?, Nat_fin = ?, Inter_debut = ?, Inter_fin = ? WHERE Code = ?";
        $stmt = $this->connection->prepare($sql);
        $stmt->executeStatement([$natDebut, $natFin, $interDebut, $interFin, $code]);
    }

    /**
     * Delete a season
     */
    public function deleteSeason(string $code): void
    {
        $sql = "SELECT COUNT(*) FROM kp_saison WHERE Code = ?";
        $stmt = $this->connection->prepare($sql);
        $result = $stmt->executeQuery([$code]);

        if ((int) $result->fetchOne() === 0) {
            throw new \Exception("Season $code not found");
        }

        $sql = "SELECT Etat FROM kp_saison WHERE Code = ?";
        $stmt = $this->connection->prepare($sql);
        $result = $stmt->executeQuery([$code]);
        $etat = $result->fetchOne();

        if ($etat === 'A') {
            throw new \Exception("Cannot delete the active season");
        }

        $sql = "DELETE FROM kp_saison WHERE Code = ?";
        $stmt = $this->connection->prepare($sql);
        $stmt->executeStatement([$code]);
    }

    /**
     * Competitions of a season that are not yet ended (Statut != 'END'), grouped
     * by section (kp_groupe.section). Used to warn the user, when activating
     * another season, which competitions of the current season are still open.
     *
     * @return list<array{section: int, competitions: list<array{code: string, libelle: string, statut: string}>}>
     */
    public function getNonEndedCompetitionsBySection(string $season): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT c.Code, c.Libelle, c.Statut, COALESCE(g.section, 100) AS section
             FROM kp_competition c
             LEFT JOIN kp_groupe g ON c.Code_ref = g.Groupe
             WHERE c.Code_saison = ? AND (c.Statut IS NULL OR c.Statut != 'END')
             ORDER BY section, c.Code",
            [$season]
        );

        $bySection = [];
        foreach ($rows as $row) {
            $section = (int) $row['section'];
            $bySection[$section] ??= ['section' => $section, 'competitions' => []];
            $bySection[$section]['competitions'][] = [
                'code' => $row['Code'],
                'libelle' => $row['Libelle'],
                'statut' => $row['Statut'] ?? 'ATT',
            ];
        }

        return array_values($bySection);
    }

    /**
     * Activate a season (deactivates all others).
     *
     * When $endPreviousSeason is true, all competitions of the previously active
     * season are moved to END (and locked), making them read-only. This is the
     * mechanism that enforces "past seasons are read-only for profiles > 2": once
     * ended, only a profile 1-2 may reopen a past competition (see
     * AdminCompetitionsController::changeStatus).
     *
     * @return int the number of competitions ended on the previous season
     */
    public function activateSeason(string $code, bool $endPreviousSeason = false): int
    {
        // Check if season exists
        $sql = "SELECT COUNT(*) FROM kp_saison WHERE Code = ?";
        $stmt = $this->connection->prepare($sql);
        $result = $stmt->executeQuery([$code]);

        if ((int) $result->fetchOne() === 0) {
            throw new \Exception("Season $code not found");
        }

        $previousSeason = $this->getActiveSeason();
        $endedCount = 0;

        $this->connection->beginTransaction();

        try {
            // End competitions of the previously active season, if requested and if
            // we are actually switching to a different season.
            if ($endPreviousSeason && $previousSeason !== null && $previousSeason !== $code) {
                $endedCount = $this->connection->executeStatement(
                    "UPDATE kp_competition SET Statut = 'END', Verrou = 'O'
                     WHERE Code_saison = ? AND (Statut IS NULL OR Statut != 'END')",
                    [$previousSeason]
                );
            }

            // Deactivate all seasons
            $sql = "UPDATE kp_saison SET Etat = 'I' WHERE Etat = 'A'";
            $this->connection->executeStatement($sql);

            // Activate the selected season
            $sql = "UPDATE kp_saison SET Etat = 'A' WHERE Code = ?";
            $stmt = $this->connection->prepare($sql);
            $stmt->executeStatement([$code]);

            $this->connection->commit();
        } catch (\Exception $e) {
            $this->connection->rollBack();
            throw $e;
        }

        return (int) $endedCount;
    }

    /**
     * Get competitions for a season
     */
    public function getCompetitions(string $seasonCode): array
    {
        $sql = "SELECT c.Code, c.Libelle, c.Code_typeclt, c.Statut, g.section
                FROM kp_competition c
                LEFT JOIN kp_groupe g ON c.Code_ref = g.Groupe
                WHERE c.Code_saison = ?
                ORDER BY COALESCE(g.section, 100), COALESCE(g.ordre, 999), c.Code_tour, c.GroupOrder, c.Code";

        $stmt = $this->connection->prepare($sql);
        $result = $stmt->executeQuery([$seasonCode]);

        return array_map(function ($row) {
            return [
                'code' => $row['Code'],
                'libelle' => $row['Libelle'],
                'typeClassement' => $row['Code_typeclt'],
                'statut' => $row['Statut'],
                'section' => (int) ($row['section'] ?? 100),
            ];
        }, $result->fetchAllAssociative());
    }

    /**
     * Copy RC from one season to another
     */
    public function copyRc(string $sourceCode, string $targetCode): array
    {
        if ($sourceCode === $targetCode) {
            throw new \Exception('Source and target seasons must be different');
        }

        // RC = Désignations de rôle RC (FEATURE_DESIGNATIONS.md D4) ; le club est figé à nouveau depuis la licence (D22)
        $source = (int) $this->connection->fetchOne("SELECT COUNT(*) FROM kp_designation WHERE role = 'RC' AND saison = ?", [$sourceCode]);
        if ($source === 0) {
            throw new \Exception("No RC found for season $sourceCode");
        }

        $copied = $this->connection->executeStatement(
            "INSERT IGNORE INTO kp_designation (saison, role, perimetre_type, perimetre_id, matric, club, autorite, ordre, qualite, created_by)
             SELECT ?, d.role, d.perimetre_type, d.perimetre_id, d.matric, NULLIF(l.Numero_club, ''), d.autorite, d.ordre, d.qualite, 'COPIE'
             FROM kp_designation d
             LEFT JOIN kp_licence l ON l.Matric = d.matric
             WHERE d.role = 'RC' AND d.saison = ?",
            [$targetCode, $sourceCode]
        );

        return [
            'message' => 'RC copied successfully',
            'copied' => $copied,
            'skipped' => $source - $copied,
        ];
    }

    /**
     * Copy competitions from one season to another
     */
    public function copyCompetitions(string $sourceCode, string $targetCode, array $competitionCodes, bool $copyMatches = false): array
    {
        if ($sourceCode === $targetCode) {
            throw new \Exception('Source and target seasons must be different');
        }

        if (empty($competitionCodes)) {
            throw new \Exception('At least one competition code is required');
        }

        $this->assertSeasonsExist($sourceCode, $targetCode);

        $yearOffset = (int)$targetCode - (int)$sourceCode;

        $this->connection->beginTransaction();

        try {
            $copied = 0;
            $skipped = 0;
            $journeesCopied = 0;
            $matchesCopied = 0;
            $details = [];

            foreach ($competitionCodes as $code) {
                // Check if competition already exists in target
                $sql = "SELECT COUNT(*) FROM kp_competition WHERE Code = ? AND Code_saison = ?";
                $stmt = $this->connection->prepare($sql);
                $result = $stmt->executeQuery([$code, $targetCode]);

                if ((int) $result->fetchOne() > 0) {
                    $skipped++;
                    $details[] = ['code' => $code, 'status' => 'skipped', 'reason' => 'already exists'];
                    continue;
                }

                // Get source competition
                $sql = "SELECT * FROM kp_competition WHERE Code = ? AND Code_saison = ?";
                $stmt = $this->connection->prepare($sql);
                $result = $stmt->executeQuery([$code, $sourceCode]);
                $compet = $result->fetchAssociative();

                if (!$compet) {
                    $details[] = ['code' => $code, 'status' => 'skipped', 'reason' => 'not found in source'];
                    continue;
                }

                $isTypeCP = $compet['Code_typeclt'] === 'CP';

                // Insert new competition
                $sql = "INSERT INTO kp_competition (
                    Code, Code_saison, Code_niveau, Libelle, Soustitre, Soustitre2,
                    Web, BandeauLink, LogoLink, SponsorLink, En_actif, Titre_actif,
                    Bandeau_actif, Logo_actif, Sponsor_actif, Kpi_ffck_actif,
                    ToutGroup, TouteSaisons, Code_ref, GroupOrder, Code_typeclt,
                    points_grid, multi_competitions, ranking_structure_type, goalaverage,
                    Age_min, Age_max, Sexe, Code_tour, Nb_equipes, Verrou, Statut,
                    Qualifies, Elimines, Points, Date_calcul, Mode_calcul,
                    Date_publication, Date_publication_calcul, Mode_publication_calcul,
                    Code_uti_calcul, Code_uti_publication, Publication, Date_publi,
                    Code_uti_publi, commentairesCompet
                ) VALUES (
                    ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?
                )";

                $stmt = $this->connection->prepare($sql);
                $stmt->executeStatement([
                    $compet['Code'],
                    $targetCode,
                    $compet['Code_niveau'],
                    $compet['Libelle'],
                    $compet['Soustitre'],
                    $compet['Soustitre2'],
                    $compet['Web'],
                    $compet['BandeauLink'],
                    $compet['LogoLink'],
                    $compet['SponsorLink'],
                    $compet['En_actif'],
                    $compet['Titre_actif'],
                    $compet['Bandeau_actif'],
                    $compet['Logo_actif'],
                    $compet['Sponsor_actif'],
                    $compet['Kpi_ffck_actif'],
                    $compet['ToutGroup'],
                    $compet['TouteSaisons'],
                    $compet['Code_ref'],
                    $compet['GroupOrder'],
                    $compet['Code_typeclt'],
                    $compet['points_grid'] ?? null,
                    $compet['multi_competitions'] ?? null,
                    $compet['ranking_structure_type'] ?? 'team',
                    $compet['goalaverage'] ?? 'gen',
                    $compet['Age_min'],
                    $compet['Age_max'],
                    $compet['Sexe'],
                    $compet['Code_tour'],
                    0, // Nb_equipes = 0
                    'N', // Verrou = 'N'
                    'ATT', // Statut = 'ATT'
                    $compet['Qualifies'],
                    $compet['Elimines'],
                    $compet['Points'],
                    '0000-00-00 00:00:00',
                    $compet['Mode_calcul'],
                    '0000-00-00 00:00:00',
                    '0000-00-00 00:00:00',
                    $compet['Mode_publication_calcul'],
                    '',
                    '',
                    '', // Publication = ''
                    '0000-00-00 00:00:00',
                    '',
                    '' // commentairesCompet
                ]);

                $copied++;

                // Copy journees, earliest first: it is the one kept for a CP copy without matches
                $sql = "SELECT * FROM kp_journee WHERE Code_competition = ? AND Code_saison = ?
                        ORDER BY (Date_debut IS NULL OR Date_debut = '0000-00-00'), Date_debut, Niveau, Id";
                $stmt = $this->connection->prepare($sql);
                $result = $stmt->executeQuery([$code, $sourceCode]);
                $journees = $result->fetchAllAssociative();

                // For CP type without copyMatches, only copy first journee
                if ($isTypeCP && !$copyMatches && count($journees) > 0) {
                    $journees = [reset($journees)];
                }

                $competitionMatches = 0;

                foreach ($journees as $journee) {
                    $oldIdJournee = $journee['Id'];
                    $newDateDebut = $this->adjustDateSameWeekday($journee['Date_debut'], $yearOffset);
                    $newDateFin = $this->adjustDateSameWeekday($journee['Date_fin'], $yearOffset);

                    $sql = "INSERT INTO kp_journee (
                        Id, Code_competition, Code_saison, Date_debut, Date_fin,
                        Nom, Libelle, Lieu, Departement, Plan_eau,
                        Responsable_insc, Responsable_insc_adr, Responsable_insc_cp, Responsable_insc_ville,
                        Responsable_R1, Etat, Type, Code_organisateur, Organisateur,
                        Organisateur_adr, Organisateur_cp, Organisateur_ville,
                        Delegue, ChefArbitre, Validation, Code_uti, Phase, Niveau, Etape,
                        Nbequipes, Publication, Id_dupli, Public_prin, Public_sec
                    ) VALUES (
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?,
                        ?, ?, ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?
                    )";

                    $stmt = $this->connection->prepare($sql);
                    $newIdJournee = $this->gamedayCreator->insertWithNextId(fn (int $newId) => $stmt->executeStatement([
                        $newId,
                        $code,
                        $targetCode,
                        $newDateDebut,
                        $newDateFin,
                        $journee['Nom'],
                        $journee['Libelle'],
                        '', // Lieu
                        '', // Departement
                        '', // Plan_eau
                        '', // Responsable_insc
                        '', // Responsable_insc_adr
                        '', // Responsable_insc_cp
                        '', // Responsable_insc_ville
                        '', // Responsable_R1
                        $journee['Etat'],
                        $journee['Type'],
                        '', // Code_organisateur
                        '', // Organisateur
                        '', // Organisateur_adr
                        '', // Organisateur_cp
                        '', // Organisateur_ville
                        '', // Delegue
                        '', // ChefArbitre
                        'N', // Validation
                        '',
                        $journee['Phase'],
                        $journee['Niveau'],
                        $journee['Etape'],
                        $journee['Nbequipes'],
                        '', // Publication
                        null, // Id_dupli
                        $journee['Public_prin'],
                        $journee['Public_sec']
                    ]));

                    $journeesCopied++;

                    // Copy matches for CP type if copyMatches is true
                    if ($isTypeCP && $copyMatches) {
                        $sql = "SELECT * FROM kp_match WHERE Id_journee = ?";
                        $stmt = $this->connection->prepare($sql);
                        $result = $stmt->executeQuery([$oldIdJournee]);
                        $matches = $result->fetchAllAssociative();

                        foreach ($matches as $match) {
                            $newDateMatch = $this->adjustDateSameWeekday($match['Date_match'], $yearOffset);

                            $sql = "INSERT INTO kp_match (
                                Id_journee, Libelle, Type, Statut, Date_match, Heure_match, Heure_fin,
                                Terrain, Numero_ordre, Periode,
                                Id_equipeA, Id_equipeB, ColorA, ColorB,
                                ScoreA, ScoreB, ScoreDetailA, ScoreDetailB, CoeffA, CoeffB,
                                Commentaires_officiels, Commentaires,
                                Arbitre_principal, Arbitre_secondaire,
                                Matric_arbitre_principal, Matric_arbitre_secondaire,
                                Secretaire, Chronometre, Timeshoot, Ligne1, Ligne2,
                                Publication, Code_uti, Validation
                            ) VALUES (
                                ?, ?, ?, ?, ?, ?, ?,
                                ?, ?, ?,
                                ?, ?, ?, ?,
                                ?, ?, ?, ?, ?, ?,
                                ?, ?,
                                ?, ?,
                                ?, ?,
                                ?, ?, ?, ?, ?,
                                ?, ?, ?
                            )";

                            $stmt = $this->connection->prepare($sql);
                            $stmt->executeStatement([
                                $newIdJournee,
                                $match['Libelle'],
                                $match['Type'],
                                'ATT',
                                $newDateMatch,
                                $match['Heure_match'],
                                '00:00:00',
                                $match['Terrain'],
                                $match['Numero_ordre'],
                                $match['Periode'],
                                null, null, null, null,
                                null, null, null, null, 1, 1,
                                null, null,
                                null, null,
                                null, null,
                                null, null, null, null, null,
                                '', '', ''
                            ]);

                            $competitionMatches++;
                        }
                    }
                }

                $matchesCopied += $competitionMatches;

                $details[] = [
                    'code' => $code,
                    'status' => 'copied',
                    'journees' => count($journees),
                    'matches' => $competitionMatches
                ];
            }

            $this->connection->commit();

            return [
                'message' => 'Competitions copied successfully',
                'copied' => $copied,
                'skipped' => $skipped,
                'journeesCopied' => $journeesCopied,
                'matchesCopied' => $matchesCopied,
                'details' => $details,
            ];
        } catch (\Exception $e) {
            $this->connection->rollBack();
            throw $e;
        }
    }

    private function assertSeasonsExist(string ...$codes): void
    {
        foreach ($codes as $code) {
            if ($this->connection->fetchOne('SELECT 1 FROM kp_saison WHERE Code = ?', [$code]) === false) {
                throw new \Exception("Unknown season $code");
            }
        }
    }

    /**
     * Adjust date to keep same weekday after year offset
     */
    private function adjustDateSameWeekday(?string $dateStr, int $yearOffset): ?string
    {
        if (empty($dateStr) || $dateStr === '0000-00-00') {
            return $dateStr;
        }

        $date = new \DateTime($dateStr);
        $originalDayOfWeek = (int) $date->format('N');

        $date->modify("+$yearOffset years");

        $newDayOfWeek = (int) $date->format('N');
        $dayDiff = $originalDayOfWeek - $newDayOfWeek;

        if ($dayDiff > 3) {
            $dayDiff -= 7;
        } elseif ($dayDiff < -3) {
            $dayDiff += 7;
        }

        $date->modify("$dayDiff days");

        return $date->format('Y-m-d');
    }
}
