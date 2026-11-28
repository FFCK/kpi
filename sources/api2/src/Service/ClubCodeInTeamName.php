<?php

namespace App\Service;

/**
 * Detects team names that start with a club code ("3512 - Acigné VII", "CR04 CR Pays de Loire"):
 * a typical import residue, usually a duplicate of the same team without the code.
 */
final class ClubCodeInTeamName
{
    /** Codes in "NNNN - ", "NNCD - " (dash required) or "CRNN" (dash optional). */
    private const GENERIC = '/^((\d{4}|\d{2}CD)\s*-\s*|CR\d{2}\b\s*-?\s*)\S/u';

    public static function matches(string $name, ?string $clubCode): bool
    {
        $name = trim($name);

        if ($clubCode !== null && $clubCode !== '' && preg_match('/^' . preg_quote($clubCode, '/') . '[\s-]+\S/iu', $name) === 1) {
            return true;
        }

        return preg_match(self::GENERIC, $name) === 1;
    }
}
