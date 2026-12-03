<?php

namespace App\Tests\Unit\Competition;

use App\Competition\PointsScale;
use PHPUnit\Framework\TestCase;

/**
 * Barème « V-N-P-F » d'une compétition (kp_competition.Points), lu par le calcul de
 * classement pour les points de confrontation directe.
 */
final class PointsScaleTest extends TestCase
{
    public function testParsesTheCompetitionScale(): void
    {
        self::assertSame([3, 1, 0, 0], PointsScale::parse('3-1-0-0'));
    }

    public function testFallsBackToTheDefaultScaleWhenTheCompetitionHasNone(): void
    {
        self::assertSame([4, 2, 1, 0], PointsScale::parse(null));
        self::assertSame([4, 2, 1, 0], PointsScale::parse(''));
    }

    public function testCompletesAShortScaleWithTheDefaultValues(): void
    {
        self::assertSame([5, 2, 1, 0], PointsScale::parse('5'));
    }
}
