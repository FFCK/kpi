<?php

namespace App\Tests\Unit\Cms;

use App\Cms\MediaLibrary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** ADM-CMS-23 : le plus grand côté d'une photo enregistrée ne dépasse pas 2560 px, proportions gardées. */
final class MediaReducedSizeTest extends TestCase
{
    /** @return iterable<string, array{int, int, array{int, int}}> */
    public static function sizes(): iterable
    {
        yield 'paysage' => [4000, 3000, [2560, 1920]];
        yield 'portrait' => [3000, 4000, [1920, 2560]];
        yield 'déjà à la limite' => [2560, 1440, [2560, 1440]];
        yield 'plus petite : pas agrandie' => [800, 600, [800, 600]];
        yield 'bande très fine : au moins 1 px' => [10000, 2, [2560, 1]];
    }

    /** @param array{int, int} $expected */
    #[DataProvider('sizes')]
    public function testAdmCms23ReducedSize(int $width, int $height, array $expected): void
    {
        self::assertSame($expected, MediaLibrary::reducedSize($width, $height));
    }
}
