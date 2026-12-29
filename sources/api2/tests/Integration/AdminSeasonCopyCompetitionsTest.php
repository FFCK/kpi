<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

/**
 * Ce que copie (ou non) « Opérations › Compétitions › Copier les compétitions »
 * (POST /admin/operations/seasons/copy-competitions). Référence : DOC/user/BULK_COMPETITION_COPY.md.
 *
 * Les saisons 2998 (source) et 2999 (cible) viennent des fixtures ; les compétitions TCPY* sont créées par le test.
 */
final class AdminSeasonCopyCompetitionsTest extends ApiTestCase
{
    private const SOURCE = '2998';
    private const TARGET = '2999';
    private const CP = 'TCPY';
    private const CHPT = 'TCPYCHPT';

    private Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = $this->beginWrites();

        foreach ([self::CP => 'CP', self::CHPT => 'CHPT'] as $code => $type) {
            $this->db->insert('kp_competition', [
                'Code' => $code, 'Code_saison' => self::SOURCE, 'Code_typeclt' => $type, 'Libelle' => 'Copie',
                'Code_ref' => 'N1H', 'BandeauLink' => 'B-TCPY-2998.jpg', 'LogoLink' => '', 'SponsorLink' => '',
                'Bandeau_actif' => 'O', 'Nb_equipes' => 8, 'Qualifies' => 2, 'Elimines' => 1,
                'Statut' => 'END', 'Verrou' => 'O', 'Publication' => 'O', 'commentairesCompet' => 'note',
            ]);
        }
        foreach ([99001 => self::CP, 99002 => self::CP, 99003 => self::CHPT] as $id => $code) {
            $this->db->insert('kp_journee', [
                'Id' => $id, 'Code_competition' => $code, 'Code_saison' => self::SOURCE,
                'Date_debut' => '2025-04-05', 'Date_fin' => '2025-04-06', 'Nom' => 'Tournoi', 'Phase' => "Phase $id",
                'Niveau' => 2, 'Etape' => 3, 'Nbequipes' => 4, 'Type' => 'E', 'Lieu' => 'Avranches',
                'Plan_eau' => 'Lac', 'Organisateur' => 'Club', 'Delegue' => 'Delegue', 'Publication' => 'O',
            ]);
            $this->db->insert('kp_match', [
                'Id_journee' => $id, 'Libelle' => '[T1/T2]', 'Date_match' => '2025-04-06', 'Heure_match' => '09:30',
                'Terrain' => '2', 'Numero_ordre' => 12, 'Id_equipeA' => 1, 'Id_equipeB' => 2, 'ScoreA' => '3',
                'ScoreB' => '1', 'Arbitre_principal' => 'Arbitre', 'Statut' => 'END', 'Publication' => 'O',
                'Validation' => 'O',
            ]);
        }
        $this->db->insert('kp_competition_equipe', [
            'Code_compet' => self::CP, 'Code_saison' => self::SOURCE, 'Libelle' => 'Equipe',
        ]);
    }

    public function testCompetitionSettingsAreKeptAndItsStateIsReset(): void
    {
        $this->copy([self::CP], true);

        $copy = $this->db->fetchAssociative('SELECT * FROM kp_competition WHERE Code = ? AND Code_saison = ?', [self::CP, self::TARGET]);
        $this->assertColumns([
            'Libelle' => 'Copie', 'Code_ref' => 'N1H', 'BandeauLink' => 'B-TCPY-2998.jpg', 'Bandeau_actif' => 'O',
            'Qualifies' => 2, 'Elimines' => 1,
            'Nb_equipes' => 0, 'Statut' => 'ATT', 'Verrou' => 'N', 'Publication' => '', 'commentairesCompet' => '',
        ], $copy);
    }

    public function testGamedayStructureIsKeptDatesShiftedOnTheSameWeekdayAndPlaceAndOfficialsCleared(): void
    {
        $this->copy([self::CP], true);

        $copy = $this->copiedGamedays(self::CP)[0];
        $this->assertColumns([
            'Nom' => 'Tournoi', 'Niveau' => 2, 'Etape' => 3, 'Nbequipes' => 4, 'Type' => 'E',
            // samedi 5 et dimanche 6 avril 2025 -> samedi 4 et dimanche 5 avril 2026
            'Date_debut' => '2026-04-04', 'Date_fin' => '2026-04-05',
            'Lieu' => '', 'Plan_eau' => '', 'Organisateur' => '', 'Delegue' => '', 'Publication' => '',
        ], $copy);
    }

    public function testCopiedMatchKeepsItsSlotAndLosesTeamsScoresAndOfficials(): void
    {
        $result = $this->copy([self::CP], true);

        self::assertSame([2, 2], [$result['journeesCopied'], $result['matchesCopied']]);
        $copy = $this->copiedMatches(self::CP)[0];
        $this->assertColumns([
            'Libelle' => '[T1/T2]', 'Date_match' => '2026-04-05', 'Heure_match' => '09:30', 'Terrain' => '2',
            'Numero_ordre' => 12,
            'Id_equipeA' => null, 'Id_equipeB' => null, 'ScoreA' => null, 'ScoreB' => null,
            'Arbitre_principal' => null, 'Statut' => 'ATT', 'Publication' => '', 'Validation' => '',
        ], $copy);
    }

    public function testCpCopyWithoutMatchesKeepsASingleGameday(): void
    {
        $result = $this->copy([self::CP], false);

        self::assertSame([1, 0], [$result['journeesCopied'], $result['matchesCopied']]);
        self::assertCount(1, $this->copiedGamedays(self::CP));
    }

    public function testChampionshipMatchesAreNeverCopied(): void
    {
        $result = $this->copy([self::CHPT], true);

        self::assertSame([1, 0], [$result['journeesCopied'], $result['matchesCopied']]);
        self::assertSame([], $this->copiedMatches(self::CHPT));
    }

    public function testTeamsAreNotCopiedAndAnExistingCompetitionIsSkipped(): void
    {
        $this->copy([self::CP], true);

        self::assertSame(0, (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM kp_competition_equipe WHERE Code_compet = ? AND Code_saison = ?',
            [self::CP, self::TARGET]
        ));
        $second = $this->copy([self::CP], true);
        self::assertSame([0, 1, 0], [$second['copied'], $second['skipped'], $second['journeesCopied']]);
    }

    public function testHiddenGamedayStaysHiddenFromThePublicCalendar(): void
    {
        $this->db->update('kp_journee', ['Public_prin' => 'N', 'Public_sec' => 'N'], ['Id' => 99001]);

        $this->copy([self::CP], false);

        $this->assertColumns(['Public_prin' => 'N', 'Public_sec' => 'N'], $this->copiedGamedays(self::CP)[0]);
    }

    public function testCpCopyWithoutMatchesKeepsTheEarliestGameday(): void
    {
        // La journée d'Id le plus petit est la finale ; la poule, créée après, se joue avant
        $this->db->update('kp_journee', ['Date_debut' => '2025-04-06', 'Phase' => 'Finale'], ['Id' => 99001]);
        $this->db->update('kp_journee', ['Phase' => 'Poule'], ['Id' => 99002]);

        $this->copy([self::CP], false);

        self::assertSame('Poule', $this->copiedGamedays(self::CP)[0]['Phase']);
    }

    public function testUnknownSeasonIsRefusedAndNothingIsWritten(): void
    {
        foreach ([[self::SOURCE, '1234'], ['1234', self::TARGET]] as [$source, $target]) {
            $this->requestAs('TSUPER', 'POST', '/admin/operations/seasons/copy-competitions', [
                'sourceCode' => $source, 'targetCode' => $target, 'competitionCodes' => [self::CP],
            ], 400);
        }

        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM kp_competition WHERE Code_saison = ?', ['1234']));
    }

    public function testEachCompetitionReportsItsOwnCounts(): void
    {
        $this->db->update('kp_competition', ['Code_typeclt' => 'CP'], ['Code' => self::CHPT, 'Code_saison' => self::SOURCE]);

        $result = $this->copy([self::CP, self::CHPT], true);

        self::assertSame([2, 1], array_column($result['details'], 'matches'));
        self::assertSame(3, $result['matchesCopied']);
    }

    /**
     * @param list<string> $codes
     *
     * @return array<mixed>
     */
    private function copy(array $codes, bool $copyMatches): array
    {
        return $this->requestAs('TSUPER', 'POST', '/admin/operations/seasons/copy-competitions', [
            'sourceCode' => self::SOURCE, 'targetCode' => self::TARGET,
            'competitionCodes' => $codes, 'copyMatches' => $copyMatches,
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function copiedGamedays(string $code): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT * FROM kp_journee WHERE Code_competition = ? AND Code_saison = ? ORDER BY Id',
            [$code, self::TARGET]
        );
    }

    /** @return list<array<string, mixed>> */
    private function copiedMatches(string $code): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT m.* FROM kp_match m JOIN kp_journee j ON j.Id = m.Id_journee
             WHERE j.Code_competition = ? AND j.Code_saison = ? ORDER BY m.Id',
            [$code, self::TARGET]
        );
    }

    /**
     * @param array<string, mixed> $expected
     * @param array<string, mixed> $row
     */
    private function assertColumns(array $expected, array $row): void
    {
        self::assertSame($expected, array_replace($expected, array_intersect_key($row, $expected)));
    }
}
