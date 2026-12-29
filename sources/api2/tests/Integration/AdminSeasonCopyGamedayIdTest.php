<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

/**
 * Identifiants des journées créées par la copie de compétitions vers une nouvelle saison
 * (GAMEDAY_ID_GENERATOR.md, GID-1).
 *
 * Fixtures : TSTOL 2998 porte la journée locale 9107 et la journée « fédérale » 20085061 ; la saison 2997 n'a pas de TSTOL.
 */
final class AdminSeasonCopyGamedayIdTest extends ApiTestCase
{
    private const FIRST_FEDERAL_ID = 19000001;

    private function db(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    public function testSeasonCopyNumbersGamedaysInTheLocalRangeEvenWhenAFederalIdExists(): void
    {
        $this->beginWrites()->insert('kp_saison', ['Code' => '2997', 'Etat' => 'I']);
        $maxLocalBefore = (int) $this->db()->fetchOne('SELECT MAX(Id) FROM kp_journee WHERE Id < ?', [self::FIRST_FEDERAL_ID]);

        $this->requestAs('TSUPER', 'POST', '/admin/operations/seasons/copy-competitions', [
            'sourceCode' => '2998', 'targetCode' => '2997', 'competitionCodes' => ['TSTOL'], 'copyMatches' => false,
        ]);

        $newIds = array_map('intval', $this->db()->fetchFirstColumn(
            "SELECT Id FROM kp_journee WHERE Code_competition = 'TSTOL' AND Code_saison = '2997' ORDER BY Id"
        ));
        self::assertSame([$maxLocalBefore + 1, $maxLocalBefore + 2], $newIds);
    }
}
