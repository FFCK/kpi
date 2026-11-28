<?php

namespace App\Service;

/**
 * Detects names of "placeholder" teams, created to stand for a slot of a bracket
 * ("1er Poule A", "(Vainqueur match 41)"...) instead of a real team.
 */
final class PlaceholderTeamName
{
    private const PATTERN = '/^\(|^\d+\s*(er|e|è?me|eme)\b|\b(poule|vainqueur|perdant|winner|loser)\b/iu';

    public static function matches(string $name): bool
    {
        return preg_match(self::PATTERN, trim($name)) === 1;
    }
}
