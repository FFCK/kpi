<?php

namespace App\Discipline;

/**
 * Barème fair-play des statistiques (score par joueur et par équipe, moins = mieux), versionné par saison (ADR-0004,
 * FEATURE_CARTON_NOIR.md § 6.2). Chaque carton pèse un nombre de points selon sa couleur.
 *
 * Changer le barème, c'est ajouter une version qui commence à une saison : les saisons antérieures gardent le leur.
 * Un nouveau barème est envisagé à partir de 2027 ; tant qu'il n'est pas décidé, la version 1 s'applique.
 *
 * Tests : tests/Unit/Discipline/FairPlayRulesTest.php.
 */
final class FairPlayRules
{
    /**
     * @param string|null             $firstSeason première saison couverte, null = toutes les saisons antérieures
     * @param array<string, int>      $points      points par code de carton (`CardColor::value`)
     */
    private function __construct(
        public readonly int $version,
        public readonly ?string $firstSeason,
        private readonly array $points,
    ) {
    }

    /** Version en vigueur pour la saison : la dernière qui a commencé, la première avant toute autre. */
    public static function forSeason(string $season): self
    {
        $versions = self::versions();
        $current = $versions[0];
        foreach ($versions as $version) {
            if ($version->firstSeason !== null && (int) $season >= (int) $version->firstSeason) {
                $current = $version;
            }
        }

        return $current;
    }

    public function pointsOf(CardColor $card): int
    {
        return $this->points[$card->value];
    }

    /**
     * Expression SQL des points d'un fait de match, à sommer : les codes et les points viennent du catalogue, jamais
     * de la requête HTTP.
     *
     * @param string $column colonne du code du fait (`kp_match_detail.Id_evt_match`), ex. `b.Id_evt_match`
     */
    public function sqlPoints(string $column): string
    {
        $whens = '';
        foreach (CardColor::cases() as $card) {
            $whens .= sprintf(" WHEN '%s' THEN %d", $card->value, $this->pointsOf($card));
        }

        return sprintf('CASE %s%s ELSE 0 END', $column, $whens);
    }

    /** @return list<self> par saison de début croissante */
    private static function versions(): array
    {
        return [self::version1()];
    }

    /** Barème historique des statistiques (repris du legacy) : le rouge et le noir pèsent autant. */
    private static function version1(): self
    {
        return new self(1, null, [
            CardColor::Green->value => 1,
            CardColor::Yellow->value => 2,
            CardColor::Red->value => 4,
            CardColor::Black->value => 4,
        ]);
    }
}
