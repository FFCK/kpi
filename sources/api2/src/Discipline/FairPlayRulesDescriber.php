<?php

namespace App\Discipline;

use App\RuleCatalog\RuleCatalogDescriber;
use App\RuleCatalog\RuleCatalogDescription;
use App\RuleCatalog\RuleSection;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/** The fair-play scale in force for a season, for the `rules-catalog` PDF (FEATURE_RULES_CATALOG_PDF.md § 4). */
#[AsTaggedItem(priority: 34)]
final class FairPlayRulesDescriber implements RuleCatalogDescriber
{
    public const CODE = 'fair-play';

    private const TITLE = 'Barème fair-play des statistiques';
    private const SOURCES = ['sources/api2/src/Discipline/FairPlayRules.php', 'DOC/specs/PAGE_STATISTIQUES.md'];

    public function code(): string
    {
        return self::CODE;
    }

    public function describe(string $season): RuleCatalogDescription
    {
        $rules = FairPlayRules::forSeason($season);

        return new RuleCatalogDescription(
            title: self::TITLE,
            version: $rules->firstSeason === null
                ? sprintf('v%d (toutes les saisons)', $rules->version)
                : sprintf('v%d (depuis la saison %s)', $rules->version, $rules->firstSeason),
            sources: self::SOURCES,
            sections: [
                RuleSection::lines('Principe', ['Score d\'un joueur ou d\'une équipe : somme des points de ses cartons dans les compétitions choisies. Moins = mieux.']),
                RuleSection::table(
                    'Points par carton',
                    ['card' => 'Carton', 'code' => 'Code', 'points' => 'Points'],
                    array_map(static fn (CardColor $card): array => [
                        'card' => $card->labelFr(),
                        'code' => $card->value,
                        'points' => $rules->pointsOf($card),
                    ], CardColor::cases()),
                ),
            ],
        );
    }
}
