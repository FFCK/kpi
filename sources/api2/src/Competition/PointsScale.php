<?php

namespace App\Competition;

/**
 * Scoring system of a competition, kp_competition.Points = "V-N-P-F" (win, draw, loss, forfeit).
 */
final class PointsScale
{
    /** Scale of a competition without kp_competition.Points. */
    public const DEFAULT = '4-2-1-0';

    /**
     * Points per result [win, draw, loss, forfeit]; a missing or empty scale gives the default one,
     * a short scale is completed with the default values.
     *
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    public static function parse(?string $points): array
    {
        $parts = explode('-', $points ?: self::DEFAULT);
        $defaults = explode('-', self::DEFAULT);

        return [
            (int) $parts[0],
            (int) ($parts[1] ?? $defaults[1]),
            (int) ($parts[2] ?? $defaults[2]),
            (int) ($parts[3] ?? $defaults[3]),
        ];
    }
}
